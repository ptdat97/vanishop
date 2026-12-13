<?php

declare(strict_types=1);

namespace Modules\Notification\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Contracts\Settings;

/**
 * Xoá nhật ký gửi tin cũ hơn `notification.retention_months` (mặc định 6, db-refactor G3). Chạy hằng đêm; chạy lại an toàn.
 */
final class PruneLogsCommand extends Command
{
    public const string SETTING = 'notification.retention_months';

    protected $signature = 'vani:notification:prune';

    protected $description = 'Xoá nhật ký gửi tin cũ hơn số tháng cấu hình';

    public function handle(Settings $settings): int
    {
        $before = now()->subMonths(max(1, (int) $settings->get('core', self::SETTING, 6)));
        $expired = DB::table('notification_logs')->where('created_at', '<', $before);
        $deleted = 0;
        $expired->select('id')->useWritePdo()->chunkById(5000, function (Collection $logs) use ($expired, &$deleted): void {
            $deleted += (clone $expired)->whereIntegerInRaw('id', $logs->pluck('id')->all())->delete();
        });

        $this->info("Đã xoá {$deleted} nhật ký gửi tin cũ hơn {$before->toDateString()}.");

        return self::SUCCESS;
    }
}
