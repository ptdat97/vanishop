<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Nhân viên bấm "Chạy ngay" ở Admin → Tác vụ vận hành: chạy lệnh của tác vụ trên queue `bulk` (việc dài như dựng lại danh
 * sách sản phẩm, sao lưu không treo request). Tác vụ `background` (tạo trước ảnh) mở tiến trình nền rồi trả về ngay — không
 * bị timeout 600 giây của job (BackgroundArtisan). Dùng chung khoá `withoutOverlapping` với lịch: tác vụ đang
 * chạy theo lịch thì bỏ lượt này. Không thử lại — kết quả (kể cả lỗi) ghi vào lịch sử để nhân viên xem và bấm lại.
 */
final class RunOperationTaskJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly string $taskKey,
        public readonly ?int $staffId,
    ) {
        $this->onQueue('bulk');
    }

    public function handle(OperationTaskRegistry $tasks, OperationSchedules $schedules, OperationRunRecorder $recorder, Kernel $artisan, BackgroundArtisan $background): void
    {
        $task = $tasks->find($this->taskKey);
        if ($task === null) {
            return;
        }
        $event = $schedules->event($task->command);
        $locked = $event !== null && $event->withoutOverlapping;
        if ($locked && ! $event->mutex->create($event)) {
            $recorder->skipped($task, $this->staffId, 'extension::texts.operations.skipped_overlapping');

            return;
        }
        if ($task->background) {
            // Tiến trình nền tự ghi nhận lượt chạy; không giữ khoá của lịch (khoá hết hạn theo lịch, tiến trình có thể chạy lâu hơn).
            if ($locked) {
                $event->mutex->forget($event);
            }
            $recorder->startedInBackground($task, $this->staffId);
            $background->start($task, $this->staffId);

            return;
        }
        try {
            $recorder->runManually($task, $this->staffId, fn (BufferedOutput $output): int => $artisan->call($task->manualCommand, [], $output));
        } finally {
            if ($locked) {
                $event->mutex->forget($event);
            }
        }
    }
}
