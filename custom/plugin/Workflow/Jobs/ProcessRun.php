<?php

declare(strict_types=1);

namespace Plugin\Workflow\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Plugin\Workflow\Application\RunProcessor;

/**
 * Chạy một lượt trên hàng đợi ưu tiên thấp `low` (spec §6). Job mất (queue chưa có worker `low`, Redis xoá job) thì lịch
 * mỗi phút vẫn nhận lượt khi đến hạn dự phòng.
 */
final class ProcessRun implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const string QUEUE = 'low';

    public int $tries = 1;

    public function __construct(public readonly int $runId)
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(RunProcessor $processor): void
    {
        $processor->processPending($this->runId);
    }
}
