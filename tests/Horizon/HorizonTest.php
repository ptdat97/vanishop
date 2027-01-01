<?php

use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Modules\Extension\Application\Operations\RunOperationTaskJob;
use Modules\Extension\Persistence\Models\OperationTaskState;
use Tests\Horizon\Fixtures\RecordedJob;
use Tests\Support\KeepsReferenceData;

/*
| Job đi qua Redis và tiến trình `php artisan horizon` thật, cấu hình worker của production. Cần MySQL và Redis:
| DB_CONNECTION=mysql DB_DATABASE=vanishop_testing REDIS_HOST=127.0.0.1 vendor/bin/pest --group=horizon
*/
uses(DatabaseTruncation::class, KeepsReferenceData::class);

/** Chờ điều kiện đạt, tối đa `$seconds` giây. */
function horizonWaits(Closure $condition, int $seconds = 30): bool
{
    $deadline = microtime(true) + $seconds;
    while (microtime(true) < $deadline) {
        if ($condition()) {
            return true;
        }
        usleep(100_000);
    }

    return false;
}

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Cần MySQL: SQLite in-memory không chia sẻ giữa tiến trình.');
    }
    // Khoá riêng cho lượt test: không đụng job hay Horizon khác đang dùng chung Redis.
    $prefix = 'vani-horizon-test-'.bin2hex(random_bytes(4)).':';
    config(['queue.default' => 'redis', 'database.redis.options.prefix' => $prefix, 'database.redis.horizon.options.prefix' => $prefix.'horizon:']);
    // Hai manager này chép cấu hình lúc dựng: dựng lại để nhận tiền tố mới.
    foreach (['redis', 'queue'] as $manager) {
        app()->forgetInstance($manager);
        Facade::clearResolvedInstance($manager);
    }
    $this->environment = ['QUEUE_CONNECTION' => 'redis', 'CACHE_STORE' => 'redis', 'REDIS_PREFIX' => $prefix,
        'HORIZON_PREFIX' => $prefix.'horizon:', 'HORIZON_PRIMARY_PROCESSES' => '2'];
    $this->horizon = Process::path(base_path())->env($this->environment)->timeout(120)->start([PHP_BINARY, 'artisan', 'horizon', '--environment=production']);
    $this->status = fn (): ?int => Process::path(base_path())->env($this->environment)->run([PHP_BINARY, 'artisan', 'horizon:status'])->exitCode();
});

afterEach(function () {
    if (($this->horizon ?? null) instanceof InvokedProcess && $this->horizon->running()) {
        $this->horizon->signal(SIGTERM);
        horizonWaits(fn (): bool => ! $this->horizon->running(), 20) ?: $this->horizon->stop(1);
    }
    if (isset($this->environment)) {
        foreach (['default', 'cache'] as $connection) {
            $redis = Redis::connection($connection);
            foreach ($redis->keys('*') as $key) {
                $redis->del(substr($key, strlen($this->environment['REDIS_PREFIX'])));
            }
        }
    }
});

it('Horizon nhận job ở mọi queue của dự án, ghi job lỗi, dừng êm khi deploy', function () {
    // Ghi rõ tên, không đọc từ config/horizon.php: bỏ sót một queue ở đó thì test phải đỏ.
    $queues = ['notifications', 'fulfillment', 'default', 'catalog-sync', 'low', 'bulk'];
    foreach ($queues as $queue) {
        RecordedJob::dispatch()->onQueue($queue);
    }
    RecordedJob::dispatch(broken: true)->onQueue('low');
    // Job thật của Core, như nhân viên bấm Chạy ngay.
    RunOperationTaskJob::dispatch('cache.prune-durable', null);

    $done = fn (): array => Redis::connection()->lrange(RecordedJob::KEY, 0, -1);
    expect(horizonWaits(fn (): bool => count($done()) === count($queues)))->toBeTrue($this->horizon->output().$this->horizon->errorOutput())
        ->and($done())->toEqualCanonicalizing($queues)
        ->and(horizonWaits(fn (): bool => OperationTaskState::query()->where('task_key', 'cache.prune-durable')->whereNotNull('last_succeeded_at')->exists()))->toBeTrue()
        ->and(horizonWaits(fn (): bool => DB::table('failed_jobs')->where('connection', 'redis')->where('queue', 'low')->exists()))->toBeTrue()
        ->and(($this->status)())->toBe(0);

    Process::path(base_path())->env($this->environment)->run([PHP_BINARY, 'artisan', 'horizon:terminate'])->throw();

    expect(horizonWaits(fn (): bool => ! $this->horizon->running()))->toBeTrue()
        ->and(($this->status)())->not->toBe(0);

    // Horizon dừng: job nằm lại trên Redis, không mất.
    RecordedJob::dispatch()->onQueue('default');
    expect(Queue::connection('redis')->size('default'))->toBe(1);
});
