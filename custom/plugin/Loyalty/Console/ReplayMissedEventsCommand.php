<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Console;

use Illuminate\Console\Command;
use Plugin\Loyalty\Application\MissedEvents;

/**
 * Hằng đêm (spec §6): bù điểm cho đơn mà listener không chạy. Chạy lại không bù trùng.
 */
final class ReplayMissedEventsCommand extends Command
{
    protected $signature = 'vani:loyalty:replay {--days=7 : Đơn đổi trạng thái trong N ngày qua; tăng lên khi plugin đã tắt lâu hơn}';

    protected $description = 'Bù điểm cho đơn đã huỷ, trả hàng, hoàn tất mà sổ điểm chưa ghi';

    public function handle(MissedEvents $events): int
    {
        $this->info("Đã bù điểm cho {$events->replay(max(1, (int) $this->option('days')))} đơn.");

        return self::SUCCESS;
    }
}
