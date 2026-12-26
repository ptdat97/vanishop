<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Cache;
use Modules\Shared\Contracts\Data\OperationTask;

/**
 * Khoá chống chạy trùng của lượt "Chạy ngay". Tác vụ có lịch dùng đúng khoá `withoutOverlapping` của lịch; tác vụ không có lịch
 * có khoá riêng theo mã.
 *
 * Khoá tự hết hạn ngay sau giới hạn thời gian của lượt chạy, không theo hạn 24 giờ của lịch: worker bị kill thì `finally` không
 * chạy, khoá còn lại sẽ làm lịch bỏ mọi lượt cho tới khi hết hạn.
 */
final class OperationLocks
{
    public function __construct(private readonly OperationSchedules $schedules) {}

    public function acquire(OperationTask $task, int $seconds): bool
    {
        $minutes = (int) ceil($seconds / 60) + 1;
        $event = $this->scheduled($task);
        if ($event === null) {
            return (bool) Cache::lock(self::name($task), $minutes * 60)->get();
        }
        // Bản sao: không đổi hạn khoá của chính lịch.
        $manual = clone $event;
        $manual->expiresAt = $minutes;

        return (bool) $manual->mutex->create($manual);
    }

    public function release(OperationTask $task): void
    {
        $event = $this->scheduled($task);
        $event === null ? Cache::lock(self::name($task))->forceRelease() : $event->mutex->forget($event);
    }

    private function scheduled(OperationTask $task): ?Event
    {
        $event = $this->schedules->event($task->command);

        return $event?->withoutOverlapping === true ? $event : null;
    }

    private static function name(OperationTask $task): string
    {
        return "vani:operation-task:{$task->key}";
    }
}
