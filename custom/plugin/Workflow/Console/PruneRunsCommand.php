<?php

declare(strict_types=1);

namespace Plugin\Workflow\Console;

use Illuminate\Console\Command;
use Plugin\Workflow\Persistence\WorkflowRun;

/**
 * Lượt xong / bỏ qua / hết hạn / huỷ giữ 90 ngày; lượt lỗi giữ đến khi xử lý (spec §6).
 */
final class PruneRunsCommand extends Command
{
    public const int KEEP_DAYS = 90;

    protected $signature = 'vani:workflow:prune';

    protected $description = 'Xoá lượt tự động hoá đã kết thúc quá 90 ngày';

    public function handle(): int
    {
        $deleted = WorkflowRun::query()
            ->whereIn('status', [WorkflowRun::DONE, WorkflowRun::SKIPPED, WorkflowRun::EXPIRED, WorkflowRun::CANCELLED])
            ->where('updated_at', '<', now()->subDays(self::KEEP_DAYS))
            ->delete();
        $this->info("Deleted {$deleted} run(s).");

        return self::SUCCESS;
    }
}
