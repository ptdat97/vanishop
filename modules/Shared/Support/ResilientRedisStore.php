<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Closure;
use Illuminate\Cache\Lock;
use Illuminate\Cache\RedisStore;
use Illuminate\Contracts\Cache\Lock as LockContract;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Contracts\Redis\Factory as Redis;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use RedisException;
use Throwable;

/**
 * Store cache `redis` có dự phòng (ADR-053). Redis lỗi (chưa chạy, mất mạng, hết bộ nhớ) thì thao tác chuyển sang store
 * dự phòng (`cache.stores.redis.fallback`, mặc định `database`) thay vì làm hỏng request: cài đặt, giới hạn tần suất,
 * khoá scheduler `onOneServer`, cache trang vẫn chạy, chỉ chậm hơn.
 *
 * - **Cầu dao theo node** (RedisCacheBreaker): lỗi một lần thì cả node dùng store dự phòng `retry_after` giây rồi mới thử
 *   lại — request không phải chờ timeout kết nối ở mỗi thao tác.
 * - **Không đọc dữ liệu cũ**: thay đổi trong lúc Redis lỗi (xoá cache cài đặt, phiên bản tag cache trang) chỉ ghi vào store
 *   dự phòng, nên Redis hồi phục thì bản trên Redis đã cũ → tiến trình đóng cầu dao xoá DB cache của Redis. Ngược lại, lúc
 *   mở cầu dao xoá store dự phòng (còn bản của lần lỗi trước). Không xoá được khi DB cache trùng DB của queue/session
 *   (FLUSHDB xoá cả job) — ghi log, dữ liệu cũ hết theo TTL; `vani:security:check` cảnh báo cấu hình này.
 * - **Phiên** (`SESSION_DRIVER=redis` dùng bản sao store này với kết nối của phiên): cũng chuyển sang store dự phòng,
 *   không xoá gì khi hồi phục — khách đăng nhập trong lúc lỗi phải đăng nhập lại.
 *
 * Chỉ lỗi của Redis (RedisException, Predis) mới chuyển; lỗi khác ném tiếp.
 */
final class ResilientRedisStore extends RedisStore
{
    /** Giữ kết luận "Redis dùng được không" trong tiến trình bấy nhiêu giây (không stat file ở mỗi thao tác). */
    private const float DECISION_SECONDS = 1.0;

    private readonly string $cacheConnection;

    private ?Store $fallbackStore = null;

    private bool $redisUsable = true;

    private float $decidedUntil = 0.0;

    /**
     * @param  Closure(): Store  $resolveFallback
     */
    public function __construct(
        Redis $redis,
        string $prefix,
        string $connection,
        mixed $serializableClasses,
        private readonly Closure $resolveFallback,
        private readonly int $retryAfter,
    ) {
        parent::__construct($redis, $prefix, $connection, $serializableClasses);
        $this->cacheConnection = $connection;
    }

    /**
     * Lỗi do Redis (kể cả bọc trong exception khác).
     */
    public static function isRedisFailure(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            foreach (['RedisException', 'RedisClusterException', 'Predis\PredisException'] as $class) {
                if ($current instanceof $class) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Kết nối Redis của cache trỏ cùng host/port/DB với kết nối `default` (queue, phiên, Horizon): FLUSHDB sẽ xoá cả job và
     * phiên đăng nhập.
     */
    public static function sharesDatabaseWithDefault(string $connection): bool
    {
        $database = fn (string $name): string => config("database.redis.{$name}.host").':'.config("database.redis.{$name}.port").'/'.config("database.redis.{$name}.database");

        return $database($connection) === $database('default');
    }

    public function breaker(): RedisCacheBreaker
    {
        return new RedisCacheBreaker((string) $this->connection, $this->retryAfter);
    }

    /**
     * Ghi nhận lỗi: true = lỗi Redis, đã mở cầu dao (thao tác chuyển sang store dự phòng); false = lỗi khác, ném tiếp.
     */
    public function failed(Throwable $exception): bool
    {
        if (! self::isRedisFailure($exception)) {
            return false;
        }
        $this->decide(false);
        if (! $this->breaker()->trip()) {
            return true;
        }
        Log::warning('Cache: Redis lỗi, chuyển sang store dự phòng.', ['connection' => $this->connection, 'error' => $exception->getMessage(), 'retry_after' => $this->retryAfter]);
        if ($this->isCacheRole()) {
            try {
                $this->fallback()->flush();
            } catch (Throwable $flushError) {
                report($flushError);
            }
        }

        return true;
    }

    /**
     * Kết nối Redis cho mã gọi thẳng (Laravel RateLimiter tắt serializer trên kết nối): Redis lỗi thì trả kết nối giả —
     * không phải `PhpRedisConnection` nên RateLimiter đi nhánh thường qua các thao tác ở trên (store dự phòng); lệnh gọi
     * thẳng lên kết nối giả ném RedisException.
     */
    public function connection(): object
    {
        if (! $this->redisUsable()) {
            return self::unavailableConnection();
        }
        try {
            return parent::connection();
        } catch (Throwable $exception) {
            if (! $this->failed($exception)) {
                throw $exception;
            }

            return self::unavailableConnection();
        }
    }

    public function get($key): mixed
    {
        return $this->attempt(fn () => parent::get($key), fn (Store $store) => $store->get($key));
    }

    public function many(array $keys): array
    {
        return $this->attempt(fn () => parent::many($keys), fn (Store $store) => $store->many($keys));
    }

    public function manyViaPipeline(array $keys): array
    {
        return $this->attempt(fn () => parent::manyViaPipeline($keys), fn (Store $store) => $store->many($keys));
    }

    public function put($key, $value, $seconds): bool
    {
        return $this->attempt(fn () => parent::put($key, $value, $seconds), fn (Store $store) => $store->put($key, $value, $seconds));
    }

    public function putMany(array $values, $seconds): bool
    {
        return $this->attempt(fn () => parent::putMany($values, $seconds), fn (Store $store) => $store->putMany($values, $seconds));
    }

    public function foreverMany(array $values): array|bool
    {
        return $this->attempt(fn () => parent::foreverMany($values), function (Store $store) use ($values): bool {
            $stored = true;
            foreach ($values as $key => $value) {
                $stored = $store->forever((string) $key, $value) && $stored;
            }

            return $stored;
        });
    }

    public function add($key, $value, $seconds): bool
    {
        return $this->attempt(fn () => parent::add($key, $value, $seconds), function (Store $store) use ($key, $value, $seconds): bool {
            if (method_exists($store, 'add')) {
                return (bool) $store->add($key, $value, $seconds);
            }

            return $store->get($key) === null && $store->put($key, $value, $seconds);
        });
    }

    public function increment($key, $value = 1): int|bool
    {
        return $this->attempt(fn () => parent::increment($key, $value), fn (Store $store) => $store->increment($key, $value));
    }

    public function decrement($key, $value = 1): int|bool
    {
        return $this->attempt(fn () => parent::decrement($key, $value), fn (Store $store) => $store->decrement($key, $value));
    }

    public function forever($key, $value): bool
    {
        return $this->attempt(fn () => parent::forever($key, $value), fn (Store $store) => $store->forever($key, $value));
    }

    public function touch($key, $seconds): bool
    {
        return $this->attempt(fn () => parent::touch($key, $seconds), fn (Store $store) => $store->touch($key, $seconds));
    }

    public function forget($key): bool
    {
        return $this->attempt(fn () => parent::forget($key), fn (Store $store) => $store->forget($key));
    }

    public function forgetManyKeys(array $keys): array
    {
        return $this->attempt(fn () => parent::forgetManyKeys($keys), fn (Store $store) => array_map(fn (string $key): bool => $store->forget($key), array_values($keys)));
    }

    public function flush(): bool
    {
        return $this->attempt(fn () => parent::flush(), fn (Store $store) => $store->flush());
    }

    public function lock($name, $seconds = 0, $owner = null): LockContract
    {
        $owner ??= Str::random();
        $fallback = fn (string $name, int $seconds, string $owner): Lock => $this->fallbackLock($name, $seconds, $owner);
        if (! $this->redisUsable()) {
            return $fallback($name, (int) $seconds, $owner);
        }
        try {
            $primary = parent::lock($name, $seconds, $owner);
            if (! $primary instanceof Lock) {
                throw new LogicException('Khoá Redis không kế thừa Illuminate\\Cache\\Lock.');
            }
        } catch (Throwable $exception) {
            if (! $this->failed($exception)) {
                throw $exception;
            }

            return $fallback($name, (int) $seconds, $owner);
        }

        return new ResilientRedisLock($primary, $this->failed(...), $fallback, $name, (int) $seconds, $owner);
    }

    public function restoreLock($name, $owner): LockContract
    {
        return $this->lock($name, 0, $owner);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $redis
     * @param  Closure(Store): T  $fallback
     * @return T
     */
    private function attempt(Closure $redis, Closure $fallback): mixed
    {
        if (! $this->redisUsable()) {
            return $fallback($this->fallback());
        }
        try {
            return $redis();
        } catch (Throwable $exception) {
            if (! $this->failed($exception)) {
                throw $exception;
            }

            return $fallback($this->fallback());
        }
    }

    private function redisUsable(): bool
    {
        if (microtime(true) < $this->decidedUntil) {
            return $this->redisUsable;
        }
        $breaker = $this->breaker();
        $openedAt = $breaker->openedAt();
        if ($openedAt === null) {
            return $this->decide(true);
        }
        if (time() - $openedAt < $this->retryAfter) {
            return $this->decide(false);
        }

        try {
            parent::connection()->ping();
        } catch (Throwable $exception) {
            if (! self::isRedisFailure($exception)) {
                throw $exception;
            }
            $breaker->trip();

            return $this->decide(false);
        }
        $this->recovered($breaker);

        return $this->decide(true);
    }

    /**
     * Redis trả lời lại: tiến trình đóng được cầu dao xoá bản cũ trên Redis (xem mô tả class).
     */
    private function recovered(RedisCacheBreaker $breaker): void
    {
        if (! $breaker->close()) {
            return;
        }
        if (! $this->isCacheRole()) {
            Log::warning('Cache: Redis trả lời lại, thôi dùng store dự phòng.', ['connection' => $this->connection]);

            return;
        }
        if (self::sharesDatabaseWithDefault((string) $this->connection)) {
            Log::warning('Cache: Redis trả lời lại nhưng DB cache trùng DB của queue/phiên — không xoá được bản cũ, chờ hết TTL.', ['connection' => $this->connection]);

            return;
        }
        parent::flush();
        Log::warning('Cache: Redis trả lời lại, đã xoá bản cũ trên Redis và thôi dùng store dự phòng.', ['connection' => $this->connection]);
    }

    private static function unavailableConnection(): Connection
    {
        return new class extends Connection
        {
            public function command($method, array $parameters = []): never
            {
                throw new RedisException('Redis của cache đang lỗi, dùng store dự phòng (ADR-053).'); // i18n-ignore: lỗi kỹ thuật, bị bắt ngay
            }

            public function createSubscription($channels, Closure $callback, $method = 'subscribe'): never
            {
                throw new RedisException('Redis của cache đang lỗi, dùng store dự phòng (ADR-053).'); // i18n-ignore: lỗi kỹ thuật, bị bắt ngay
            }
        };
    }

    private function decide(bool $usable): bool
    {
        $this->redisUsable = $usable;
        $this->decidedUntil = microtime(true) + self::DECISION_SECONDS;

        return $usable;
    }

    /**
     * Bản dùng cho cache (không phải bản sao của phiên đã đổi kết nối).
     */
    private function isCacheRole(): bool
    {
        return $this->connection === $this->cacheConnection;
    }

    private function fallback(): Store
    {
        return $this->fallbackStore ??= ($this->resolveFallback)();
    }

    private function fallbackLock(string $name, int $seconds, string $owner): Lock
    {
        $store = $this->fallback();
        if (! $store instanceof LockProvider) {
            throw new LogicException('Store dự phòng của cache Redis không hỗ trợ khoá.');
        }
        $lock = $store->lock($name, $seconds, $owner);
        if (! $lock instanceof Lock) {
            throw new LogicException('Store dự phòng của cache Redis trả khoá không hợp lệ.');
        }

        return $lock;
    }
}
