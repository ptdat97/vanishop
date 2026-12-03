<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Closure;
use Illuminate\Cache\Lock;
use Throwable;

/**
 * Khoá của ResilientRedisStore: lấy trên Redis, Redis lỗi giữa chừng thì lấy khoá cùng tên, cùng chủ ở store dự phòng.
 * Nhả/gia hạn đi tới store đã cấp khoá.
 */
final class ResilientRedisLock extends Lock
{
    private Lock $active;

    /**
     * @param  Closure(Throwable): bool  $failed  báo lỗi cho store; trả false khi không phải lỗi Redis (ném tiếp)
     * @param  Closure(string, int, string): Lock  $fallback  khoá ở store dự phòng
     */
    public function __construct(
        private readonly Lock $primary,
        private readonly Closure $failed,
        private readonly Closure $fallback,
        string $name,
        int $seconds,
        string $owner,
    ) {
        parent::__construct($name, $seconds, $owner);
        $this->active = $primary;
    }

    public function acquire(): bool
    {
        if ($this->active !== $this->primary) {
            return (bool) $this->active->acquire();
        }
        try {
            return (bool) $this->primary->acquire();
        } catch (Throwable $exception) {
            $this->failOver($exception);

            return (bool) $this->active->acquire();
        }
    }

    public function release(): bool
    {
        return $this->onActive(fn (Lock $lock): bool => (bool) $lock->release(), false);
    }

    public function forceRelease(): void
    {
        $this->onActive(function (Lock $lock): bool {
            $lock->forceRelease();

            return true;
        }, false);
    }

    public function refresh($seconds = null): bool
    {
        return $this->onActive(fn (Lock $lock): bool => (bool) $lock->refresh($seconds), false);
    }

    /**
     * Chủ hiện tại, null = không ai giữ — `isLocked()` (mutex `withoutOverlapping` của scheduler) so với null: trả chuỗi
     * rỗng là mọi lệnh bị coi như đang chạy và bị bỏ qua.
     */
    protected function getCurrentOwner(): ?string
    {
        return $this->onActive(function (Lock $lock): ?string {
            $owner = $lock->getCurrentOwner();

            return is_string($owner) && $owner !== '' ? $owner : null;
        }, null);
    }

    /**
     * @template T
     *
     * @param  Closure(Lock): T  $operation
     * @param  T  $whenRedisFails
     * @return T
     */
    private function onActive(Closure $operation, mixed $whenRedisFails): mixed
    {
        try {
            return $operation($this->active);
        } catch (Throwable $exception) {
            if ($this->active !== $this->primary || ! ($this->failed)($exception)) {
                throw $exception;
            }

            // Khoá trên Redis không còn xác minh được: coi như đã mất.
            return $whenRedisFails;
        }
    }

    private function failOver(Throwable $exception): void
    {
        if (! ($this->failed)($exception)) {
            throw $exception;
        }
        $this->active = ($this->fallback)($this->name, $this->seconds, (string) $this->owner);
    }
}
