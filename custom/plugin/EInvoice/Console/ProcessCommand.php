<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Console;

use Illuminate\Console\Command;
use Plugin\EInvoice\Application\Invoices;

/**
 * Gửi lại hoá đơn đến hạn thử lại / còn chờ (chạy mỗi 5 phút khi plugin bật).
 */
final class ProcessCommand extends Command
{
    protected $signature = 'vani:einvoice:process {--limit=100}';

    protected $description = 'Phát hành hoá đơn điện tử đến hạn thử lại';

    public function handle(Invoices $invoices): int
    {
        $count = $invoices->processDue(max(1, (int) $this->option('limit')));
        $this->info("Đã xử lý {$count} hoá đơn.");

        return self::SUCCESS;
    }
}
