<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Modules\Shared\Contracts\Data\OperationTask;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Chạy một lượt "Chạy ngay". Dùng chung khoá `withoutOverlapping` với lịch — tác vụ đang chạy theo lịch thì bỏ lượt này.
 * - `RUN_NOW` (gọi trong request Admin): tiến trình `php artisan …` riêng, chờ xong tối đa NOW_TIMEOUT_SECONDS giây — request
 *   web không có lệnh console của module/plugin (chỉ đăng ký khi chạy dòng lệnh). Tiến trình con tự ghi nhận lượt chạy.
 * - `RUN_QUEUE` (trong RunOperationTaskJob): chạy lệnh ngay trong job.
 * - `RUN_BACKGROUND` (trong job): mở tiến trình tách rời rồi trả về ngay.
 */
final class OperationTaskExecutor
{
    /** Giới hạn chờ tác vụ `RUN_NOW` trong request (giây); quá thì dừng tiến trình, ghi lỗi. */
    public const int NOW_TIMEOUT_SECONDS = 120;

    public function __construct(
        private readonly OperationSchedules $schedules,
        private readonly OperationRunRecorder $recorder,
        private readonly Kernel $artisan,
        private readonly ArtisanProcess $process,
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
            $this->process->start($task, $staffId);

            return OperationRunRecorder::RUNNING;
        }
        try {
            $exitCode = $task->run === OperationTask::RUN_NOW
                ? $this->runInProcess($task, $staffId)
                : $this->recorder->runManually($task, $staffId, fn (BufferedOutput $output): int => $this->artisan->call($task->manualCommand, [], $output));
        } finally {
            if ($locked) {
                $event->mutex->forget($event);
            }
        }

        return $exitCode === 0 ? OperationRunRecorder::SUCCEEDED : OperationRunRecorder::FAILED;
    }

    private function runInProcess(OperationTask $task, ?int $staffId): int
    {
        $startedAt = CarbonImmutable::now()->startOfSecond();
        try {
            $result = $this->process->run($task, $staffId, self::NOW_TIMEOUT_SECONDS);
        } catch (ProcessTimedOutException) {
            $this->recorder->failedOutside($task, $staffId, $startedAt, __('extension::texts.operations.timed_out', ['seconds' => self::NOW_TIMEOUT_SECONDS]), self::logTail($task));

            return 1;
        }
        if (! $this->recorder->startedSince($task, $startedAt)) {
            $this->recorder->failedOutside($task, $staffId, $startedAt, __('extension::texts.operations.not_started', ['code' => (int) $result->exitCode()]), trim($result->errorOutput()) ?: self::logTail($task));

            return $result->exitCode() === 0 ? 1 : (int) $result->exitCode();
        }

        return (int) $result->exitCode();
    }

    private static function logTail(OperationTask $task): ?string
    {
        $log = ArtisanProcess::logPath($task);

        return is_file($log) ? (string) file_get_contents($log, false, null, max(0, (int) filesize($log) - 4000)) : null;
    }
}
