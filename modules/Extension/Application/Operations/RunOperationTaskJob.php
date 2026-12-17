<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Nhân viên bấm "Chạy ngay" ở Admin → Tác vụ vận hành với tác vụ `RUN_QUEUE`/`RUN_BACKGROUND`: chạy trên queue `bulk` (việc
 * dài như dựng lại danh sách sản phẩm, sao lưu không treo request) qua OperationTaskExecutor. Không thử lại — kết quả (kể cả
 * lỗi) ghi vào lịch sử để nhân viên xem và bấm lại.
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

    /**
     * Tag của job trong Horizon: hiện ở chi tiết job, tìm được ở Failed Jobs; theo dõi mọi lượt bằng Monitoring (tag).
     *
     * @return list<string>
     */
    public function tags(): array
    {
        $tags = ['operation-task:'.$this->taskKey];
        if ($this->staffId !== null) {
            $tags[] = 'staff:'.$this->staffId;
        }

        return $tags;
    }

    public function handle(OperationTaskRegistry $tasks, OperationTaskExecutor $executor): void
    {
        $task = $tasks->find($this->taskKey);
        if ($task !== null) {
            $executor->execute($task, $this->staffId);
        }
    }
}
