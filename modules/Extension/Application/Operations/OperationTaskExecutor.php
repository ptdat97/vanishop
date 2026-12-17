<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Illuminate\Contracts\Console\Kernel;
use Modules\Shared\Contracts\Data\OperationTask;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Chạy một lượt "Chạy ngay": trong request Admin (tác vụ `RUN_NOW`) hoặc trong job queue (RunOperationTaskJob). Dùng chung
 * khoá `withoutOverlapping` với lịch — tác vụ đang chạy theo lịch thì bỏ lượt này. Tác vụ `RUN_BACKGROUND` mở tiến trình nền
 * rồi trả về ngay (BackgroundArtisan).
 */
final class OperationTaskExecutor
{
    public function __construct(
        private readonly OperationSchedules $schedules,
        private readonly OperationRunRecorder $recorder,
        private readonly Kernel $artisan,
        private readonly BackgroundArtisan $background,
    ) {}

    /**
     * @return string kết quả: `succeeded`, `failed`, `skipped` hoặc `running` (đã mở tiến trình nền)
     */
    public function execute(OperationTask $task, ?int $staffId): string
    {
        $event = $this->schedules->event($task->command);
        $locked = $event !== null && $event->withoutOverlapping;
        if ($locked && ! $event->mutex->create($event)) {
            $this->recorder->skipped($task, $staffId, 'extension::texts.operations.skipped_overlapping');

            return OperationRunRecorder::SKIPPED;
        }
        if ($task->runsInBackground()) {
            // Tiến trình nền tự ghi nhận lượt chạy; không giữ khoá của lịch (khoá hết hạn theo lịch, tiến trình có thể chạy lâu hơn).
            if ($locked) {
                $event->mutex->forget($event);
            }
            $this->recorder->startedInBackground($task, $staffId);
            $this->background->start($task, $staffId);

            return OperationRunRecorder::RUNNING;
        }
        if ($task->run === OperationTask::RUN_NOW) {
            // Request bị PHP cắt vì quá giờ (lỗi không bắt được): ghi lượt dở là lỗi thay vì để "đang chạy".
            register_shutdown_function(fn () => $this->recorder->terminating());
        }
        try {
            $exitCode = $this->recorder->runManually($task, $staffId, fn (BufferedOutput $output): int => $this->artisan->call($task->manualCommand, [], $output));
        } finally {
            if ($locked) {
                $event->mutex->forget($event);
            }
        }

        return $exitCode === 0 ? OperationRunRecorder::SUCCEEDED : OperationRunRecorder::FAILED;
    }
}
