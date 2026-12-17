<?php

declare(strict_types=1);

namespace Modules\Extension\Console;

use Illuminate\Console\Command;
use Modules\Extension\Persistence\Models\OperationTaskRun;

/**
 * Xoá lịch sử lượt chạy tác vụ vận hành cũ hơn 30 ngày (Admin → Hệ thống → Tác vụ vận hành). Trạng thái lượt gần nhất của
 * mỗi tác vụ được giữ. Chạy hằng đêm; chạy lại an toàn.
 */
final class PruneOperationRunsCommand extends Command
{
    public const int RETENTION_DAYS = 30;

    protected $signature = 'vani:operations:prune';

    protected $description = 'Xoá lịch sử lượt chạy tác vụ vận hành cũ hơn 30 ngày';

    public function handle(): int
    {
        $before = now()->subDays(self::RETENTION_DAYS);
        $deleted = 0;
        do {
            $batch = OperationTaskRun::query()->where('started_at', '<', $before)->orderBy('id')->limit(5000)->pluck('id')->all();
            $deleted += $batch === [] ? 0 : OperationTaskRun::query()->whereIntegerInRaw('id', $batch)->delete();
        } while (count($batch) === 5000);

        $this->info("Đã xoá {$deleted} lượt chạy cũ hơn {$before->toDateString()}.");

        return self::SUCCESS;
    }
}
