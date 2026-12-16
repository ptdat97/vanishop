<?php

use App\Observability\AlertRules;
use Illuminate\Bus\Batchable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Modules\Shared\Contracts\Data\Alert;
use Modules\Shared\Support\BulkRun;
use Modules\Shared\Support\RedisCacheBreaker;

/*
| Redis có dự phòng (ADR-053) ở tầng vận hành: Redis chết thì trang vẫn chạy trên store dự phòng, /health và cảnh báo báo
| rõ; job rơi sang bảng `jobs` hoặc Horizon không chạy thì scheduler xử lý thay.
*/

/** Cache trỏ vào Redis không chạy (cổng 1, phpredis thật): kết nối bị từ chối ngay. */
function cacheOnDeadRedis(): void
{
    config([
        'database.redis.dead' => [...config('database.redis.cache'), 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 0.2],
        'cache.default' => 'redis',
        'cache.stores.redis.connection' => 'dead',
        'cache.stores.redis.lock_connection' => 'dead',
        'cache.stores.redis.fallback' => 'database',
    ]);
    app()->forgetInstance('redis');
    Cache::forgetDriver('redis');
}

afterEach(function () {
    new RedisCacheBreaker('dead', 30)->close();
});

it('Redis chết: request vẫn chạy trên store database, /health báo degraded, cảnh báo Redis dự phòng mở; Redis sống lại thì đóng', function () {
    cacheOnDeadRedis();
    config(['vanishop.health.token' => 'health-token']);

    $this->get('/')->assertOk();
    $this->getJson('/health', ['X-Health-Token' => 'health-token'])
        ->assertJsonPath('checks.cache.status', 'degraded')
        ->assertJsonPath('checks.cache.detail', 'Redis lỗi, đang dùng store dự phòng database');
    expect(app(AlertRules::class)->evaluate()['redis.fallback'])->toMatchArray(['severity' => Alert::HIGH, 'title' => 'Redis lỗi, đang chạy dự phòng'])
        ->and(app(AlertRules::class)->evaluate()['redis.fallback']['detail'])->toContain('Cache dùng store dự phòng (dead)');

    new RedisCacheBreaker('dead', 30)->close();
    expect(app(AlertRules::class)->evaluate()['redis.fallback'])->toBeNull();
});

it('QUEUE_CONNECTION=failover: job rơi sang database → cảnh báo liệt kê queue, vani:queue:fallback-work xử lý', function () {
    config(['queue.default' => 'failover', 'queue.connections.failover.connections' => ['redis', 'database']]);
    Queue::connection('database')->push(new FallbackProbeJob, '', 'notifications');

    expect(app(AlertRules::class)->evaluate()['redis.fallback']['detail'])->toContain('Job rơi sang queue dự phòng: notifications');

    $this->artisan('vani:queue:fallback-work', ['--max-time' => 5])->expectsOutputToContain('database: job rơi sang queue dự phòng')->assertSuccessful();

    expect(Cache::get('fallback-probe'))->toBeTrue()
        ->and(Queue::connection('database')->size('notifications'))->toBe(0)
        ->and(app(AlertRules::class)->evaluate()['redis.fallback'])->toBeNull();
});

it('worker database giữ chỗ đủ lâu cho job bulk và lấy lại job khi lượt giữ chỗ hết hạn', function () {
    config(['queue.default' => 'failover']);
    $queue = Queue::connection('database');
    $queue->push(new FallbackProbeJob, '', 'bulk');
    expect($queue->pop('bulk'))->not->toBeNull();

    $this->travel(601)->seconds();
    expect($queue->pop('bulk'))->toBeNull();
    $this->travel(config('queue.connections.database.retry_after') - 600)->seconds();

    $this->artisan('vani:queue:fallback-work', ['--max-time' => 5])
        ->expectsOutputToContain('database: job rơi sang queue dự phòng')->assertSuccessful();

    expect(Cache::get('fallback-probe'))->toBeTrue()
        ->and($queue->size('bulk'))->toBe(0);
});

it('Redis từ chối kết nối: lô hàng loạt vào queue bulk trên database và worker cập nhật tiến độ', function () {
    config([
        'queue.default' => 'failover',
        'database.redis.bulk-unavailable' => [...config('database.redis.default'), 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 0.2],
        'queue.connections.redis.connection' => 'bulk-unavailable',
    ]);
    app()->forgetInstance('redis');
    Redis::clearResolvedInstance('redis');

    $runId = BulkRun::dispatch('Nhập dữ liệu', [new FallbackProbeJob]);

    expect(Queue::connection('database')->size('bulk'))->toBe(1);
    $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'bulk', '--once' => true])->assertSuccessful();

    expect(Bus::findBatch($runId)?->finished())->toBeTrue();
});

it('queue Redis mà Horizon không chạy: worker dự phòng xử lý job hẹn giờ đã đến hạn', function () {
    config([
        'database.redis.vani-queue-test' => [...config('database.redis.default'), 'database' => 14, 'timeout' => 0.5],
        'queue.default' => 'redis', 'queue.connections.redis.connection' => 'vani-queue-test',
    ]);
    app()->forgetInstance('redis');
    Redis::clearResolvedInstance('redis');
    try {
        Redis::connection('vani-queue-test')->flushdb();
        $horizon = app(SupervisorRepository::class)->all();
    } catch (Throwable) {
        $this->markTestSkipped('Cần Redis tại REDIS_HOST.');
    }
    if ($horizon !== []) {
        $this->markTestSkipped('Horizon đang chạy trên máy này.');
    }
    Queue::connection('redis')->later(5, new FallbackProbeJob, '', 'bulk');
    $this->travel(6)->seconds();

    $this->artisan('vani:queue:fallback-work', ['--max-time' => 5])->expectsOutputToContain('redis: Horizon không chạy')->assertSuccessful();

    expect(Cache::get('fallback-probe'))->toBeTrue()
        ->and(Queue::connection('redis')->size('bulk'))->toBe(0);
    Redis::connection('vani-queue-test')->flushdb();
});

it('queue database (một web node): không lịch Horizon, không worker dự phòng; queue Redis thì có', function () {
    $commands = function (): array {
        app()->forgetInstance(Schedule::class);

        return array_map(fn (Event $event): string => (string) $event->command, app(Schedule::class)->events());
    };

    config(['queue.default' => 'database']);
    expect(implode("\n", $commands()))->not->toContain('horizon:snapshot')->not->toContain('vani:queue:fallback-work');

    config(['queue.default' => 'failover', 'queue.connections.failover.connections' => ['redis', 'database']]);
    expect(implode("\n", $commands()))->toContain('horizon:snapshot')->toContain('vani:queue:fallback-work');
});

final class FallbackProbeJob implements ShouldQueue
{
    use Batchable, Queueable;

    public function handle(): void
    {
        Cache::put('fallback-probe', true, 60);
    }
}
