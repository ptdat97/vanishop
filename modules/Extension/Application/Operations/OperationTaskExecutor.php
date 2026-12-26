<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Modules\Shared\Contracts\Data\OperationTask;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Chạy một lượt "Chạy ngay". Giữ khoá chống chạy trùng (OperationLocks, chung với lịch) — tác vụ đang chạy thì bỏ lượt này.
 * - `runNow` (trong request Admin): tiến trình `php artisan …` riêng, chờ xong tối đa NOW_TIMEOUT_SECONDS giây — request web
 *   không có lệnh console của module/plugin (chỉ đăng ký khi chạy dòng lệnh). Tiến trình con tự ghi nhận lượt chạy.
 * - `runInJob` (trong RunOperationTaskJob): chạy lệnh ngay trong job; tác vụ `unlimited` thì mở tiến trình tách rời rồi trả
 *   về ngay.
 */
final class OperationTaskExecutor
{
    /** Giới hạn một tác vụ chạy trong request (giây); quá thì dừng tiến trình, ghi lỗi. */
    public const int NOW_TIMEOUT_SECONDS = 30;

    public function __construct(
        private readonly OperationLocks $locks,
        private readonly OperationTaskOverview $overview,
        private readonly OperationRunRecorder $recorder,
        private readonly Kernel $artisan,
        private readonly ArtisanProcess $process,
    ) {}

    /**
     * @return string kết quả: `succeeded`, `failed` hoặc `skipped`
     */
    public function runNow(OperationTask $task, ?int $staffId): string
    {
        return $this->locked($task, $staffId, self::NOW_TIMEOUT_SECONDS, fn (): string => self::outcome($this->runInProcess($task, $staffId)));
    }

    /**
     * @return string kết quả: `succeeded`, `failed`, `skipped` hoặc `running` (đã mở tiến trình tách rời)
     */
    public function runInJob(OperationTask $task, ?int $staffId): string
    {
        return $this->locked($task, $staffId, RunOperationTaskJob::TIMEOUT_SECONDS, function () use ($task, $staffId): string {
            if (! $task->unlimited) {
                return self::outcome($this->recorder->runManually($task, $staffId, fn (BufferedOutput $output): int => $this->artisan->call($task->manualCommand, [], $output)));
            }
            // Tiến trình tách rời chạy lâu hơn mọi hạn khoá nên không giữ khoá; trạng thái "đang chạy" chặn lượt thứ hai.
            if ($this->overview->isRunning($task)) {
                return $this->skipped($task, $staffId);
            }
            $this->recorder->startedInBackground($task);
            $this->process->start($task, $staffId);

            return OperationRunRecorder::RUNNING;
        });
    }

    /**
     * @param  Closure(): string  $run
     */
    private function locked(OperationTask $task, ?int $staffId, int $seconds, Closure $run): string
    {
        if (! $this->locks->acquire($task, $seconds)) {
            return $this->skipped($task, $staffId);
        }
        try {
            return $run();
        } finally {
            $this->locks->release($task);
        }
    }

    private function skipped(OperationTask $task, ?int $staffId): string
    {
        $this->recorder->skipped($task, $staffId, 'extension::texts.operations.skipped_overlapping');

        return OperationRunRecorder::SKIPPED;
    }

    private static function outcome(int $exitCode): string
    {
        return $exitCode === 0 ? OperationRunRecorder::SUCCEEDED : OperationRunRecorder::FAILED;
    }

    /**
     * Job bị worker dừng vì quá giờ (gọi ngay trước khi worker tự kill): ghi lượt lỗi và nhả khoá. Chỉ làm khi lượt đang chạy là
     * của chính tiến trình này; worker chết kiểu khác thì khoá tự hết hạn. Lệnh đang mở transaction thì phần ghi này có thể mất
     * theo — khi đó cũng dựa vào hạn khoá, trang báo "bị ngắt".
     */
    public function timedOut(OperationTask $task, ?int $staffId): void
    {
        $startedAt = $this->recorder->runningHereSince($task);
        if ($startedAt === null) {
            return;
        }
        $this->recorder->failedOutside($task, $staffId, $startedAt, __('extension::texts.operations.queue_timed_out', ['seconds' => RunOperationTaskJob::TIMEOUT_SECONDS]), null);
        $this->locks->release($task);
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
