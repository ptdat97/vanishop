<?php

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Redis\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Modules\Shared\Support\RedisCacheBreaker;
use Modules\Shared\Support\ResilientRedisStore;

/*
| Cache Redis có dự phòng (ADR-053): Redis lỗi thì thao tác cache chuyển sang store dự phòng thay vì làm hỏng request;
| cầu dao theo node để không thử Redis ở mỗi thao tác; hồi phục thì xoá bản cũ trên Redis.
*/

/**
 * Redis giả: đếm số lần lấy kết nối; server không chạy thì phpredis ném RedisException ngay lúc kết nối
 * (`$failOnConnect`), hoặc ở lệnh đầu tiên khi kết nối được dựng lười.
 */
function brokenRedis(bool $failOnConnect = false): Factory
{
    return new class($failOnConnect) implements Factory
    {
        public int $connections = 0;

        public function __construct(private readonly bool $failOnConnect) {}

        public function connection($name = null): object
        {
            $this->connections++;
            if ($this->failOnConnect) {
                throw new RedisException('Connection refused');
            }

            return new class
            {
                public function __call(string $method, array $arguments): never
                {
                    throw new RedisException('Connection refused');
                }
            };
        }
    };
}

function resilientStore(Factory $redis, ArrayStore $fallback, string $connection, int $retryAfter = 30): ResilientRedisStore
{
    $store = new ResilientRedisStore($redis, 'test:', $connection, null, fn () => $fallback, $retryAfter);
    $store->setLockConnection($connection);

    return $store;
}

beforeEach(function () {
    $this->connection = 'test-'.uniqid();
});

afterEach(function () {
    new RedisCacheBreaker($this->connection, 30)->close();
});

it('Redis lỗi: đọc/ghi/tăng số/khoá chạy trên store dự phòng, mở cầu dao, xoá bản cũ của lần lỗi trước ở store dự phòng', function () {
    $fallback = new ArrayStore;
    $fallback->put('stale', 'từ lần lỗi trước', 60);
    $store = resilientStore(brokenRedis(), $fallback, $this->connection);

    expect($store->put('key', 'value', 60))->toBeTrue()
        ->and($store->get('key'))->toBe('value')
        ->and($store->get('stale'))->toBeNull()
        ->and($store->add('counter', 0, 60))->toBeTrue()
        ->and($store->increment('counter', 2))->toBe(2)
        ->and($store->many(['key', 'missing']))->toBe(['key' => 'value', 'missing' => null])
        ->and($store->lock('job', 10)->get())->toBeTrue()
        ->and($store->lock('job', 10)->get())->toBeFalse()
        ->and($store->breaker()->isOpen())->toBeTrue();
});

it('cầu dao mở: không thử Redis cho tới khi quá retry_after', function () {
    $redis = brokenRedis();
    $store = resilientStore($redis, new ArrayStore, $this->connection);
    $store->get('first');
    $tried = $redis->connections;

    // Tiến trình khác (request mới) trên cùng node: đọc cầu dao từ file.
    $other = resilientStore($redis, new ArrayStore, $this->connection);
    $other->put('a', 1, 60);
    $other->get('a');
    $other->lock('job', 5)->get();

    expect($tried)->toBeGreaterThan(0)
        ->and($redis->connections)->toBe($tried);
});

it('RateLimiter (gọi thẳng kết nối Redis) chạy trên store dự phòng khi Redis lỗi', function () {
    $store = resilientStore(brokenRedis(failOnConnect: true), new ArrayStore, $this->connection);
    $limiter = new RateLimiter(new Repository($store));

    expect($limiter->hit('khach', 60))->toBe(1)
        ->and($limiter->hit('khach', 60))->toBe(2)
        ->and($limiter->tooManyAttempts('khach', 2))->toBeTrue();
});

it('lỗi không phải của Redis thì ném tiếp, không mở cầu dao', function () {
    $redis = new class implements Factory
    {
        public function connection($name = null): never
        {
            throw new LogicException('lỗi lập trình');
        }
    };
    $store = resilientStore($redis, new ArrayStore, $this->connection);

    expect(fn () => $store->get('key'))->toThrow(LogicException::class)
        ->and($store->breaker()->isOpen())->toBeFalse();
});

it('khoá đã chuyển sang store dự phòng: isLocked() theo store dự phòng', function () {
    $store = resilientStore(brokenRedis(), new ArrayStore, $this->connection);
    $lock = $store->lock('schedule-mutex', 60);

    expect($lock->isLocked())->toBeFalse()
        ->and($lock->acquire())->toBeTrue()
        ->and($store->lock('schedule-mutex', 60)->isLocked())->toBeTrue();
});

it('Redis lỗi giữa lúc lấy khoá: lấy khoá cùng tên, cùng chủ ở store dự phòng rồi nhả đúng khoá đó', function () {
    $fallback = new ArrayStore;
    $store = resilientStore(brokenRedis(), $fallback, $this->connection);
    $lock = $store->lock('job', 10, 'owner-1');

    expect($lock->get())->toBeTrue()
        ->and($fallback->lock('job', 10)->get())->toBeFalse()
        ->and($lock->release())->toBeTrue()
        ->and($fallback->lock('job', 10)->get())->toBeTrue();
});

describe('Redis thật', function () {
    beforeEach(function () {
        config(['database.redis.'.$this->connection => [...config('database.redis.cache'), 'database' => 15, 'timeout' => 0.5]]);
        // TestCase có thể đã khởi tạo Redis manager trước khi cấu hình kết nối dành riêng cho test.
        app()->forgetInstance('redis');
        Redis::clearResolvedInstance('redis');

        try {
            Redis::connection($this->connection)->ping();
        } catch (Throwable) {
            $this->markTestSkipped('Cần Redis tại REDIS_HOST.');
        }
    });

    afterEach(function () {
        rescue(fn () => Redis::connection($this->connection)->flushdb(), report: false);
    });

    it('Redis trả lời lại sau retry_after: xoá bản cũ trên Redis (thay đổi lúc lỗi chỉ ghi vào store dự phòng), đóng cầu dao', function () {
        $store = resilientStore(app('redis'), new ArrayStore, $this->connection, retryAfter: 1);
        $store->forever('settings:version', 'v1');
        $breaker = $store->breaker();
        $breaker->trip();
        touch(storage_path('framework/cache/redis-down-'.$this->connection), time() - 5);

        $later = resilientStore(app('redis'), new ArrayStore, $this->connection, retryAfter: 1);

        expect($later->get('settings:version'))->toBeNull()
            ->and($breaker->openedAt())->toBeNull();
    });

    it('khoá trên Redis: isLocked() đúng trạng thái (mutex withoutOverlapping của scheduler dựa vào đây)', function () {
        $store = resilientStore(app('redis'), new ArrayStore, $this->connection);
        $lock = $store->lock('schedule-mutex', 60);

        expect($lock->isLocked())->toBeFalse()
            ->and($lock->acquire())->toBeTrue()
            ->and($store->lock('schedule-mutex', 60)->isLocked())->toBeTrue()
            ->and($lock->release())->toBeTrue()
            ->and($store->lock('schedule-mutex', 60)->isLocked())->toBeFalse();
    });

    it('bản sao cho phiên (đổi kết nối) không xoá DB khi hồi phục', function () {
        Redis::connection($this->connection)->set('test:session-id', serialize('phiên'));
        $session = resilientStore(app('redis'), new ArrayStore, 'cache', retryAfter: 1);
        $session->setConnection($this->connection);
        $session->breaker()->trip();
        touch(storage_path('framework/cache/redis-down-'.$this->connection), time() - 5);

        expect($session->get('session-id'))->toBe('phiên')
            ->and($session->breaker()->openedAt())->toBeNull();
    });

    it('CACHE_STORE=redis dùng store có dự phòng; fallback trống thì giữ store Redis gốc', function () {
        config(['cache.stores.redis.connection' => $this->connection]);
        Cache::forgetDriver('redis');
        expect(Cache::store('redis')->getStore())->toBeInstanceOf(ResilientRedisStore::class);

        config(['cache.stores.redis.fallback' => '']);
        Cache::forgetDriver('redis');
        expect(Cache::store('redis')->getStore())->not->toBeInstanceOf(ResilientRedisStore::class);
    });
});
