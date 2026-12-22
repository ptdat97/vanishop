<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Console;

use Illuminate\Console\Command;
use Plugin\EInvoice\Application\MissedInvoices;

/**
 * Hằng ngày: lập bù hoá đơn điều chỉnh, báo đơn chưa có hoá đơn gốc. Exit 1 khi còn đơn cần nhân viên lập.
 */
final class VerifyInvoicesCommand extends Command
{
    protected $signature = 'vani:einvoice:verify {--days=7 : Rà đơn thay đổi trong N ngày qua}';

    protected $description = 'Lập bù hoá đơn điều chỉnh bị thiếu và báo đơn đã giao chưa có hoá đơn (không tự lập hoá đơn gốc)';

    public function handle(MissedInvoices $invoices): int
    {
        $result = $invoices->check(max(1, (int) $this->option('days')));
        foreach ($result['missing'] as $number) {
            $this->line("{$number}: chưa có hoá đơn, bấm \"Lập hoá đơn\" ở trang đơn nếu cần");
        }
        $this->info("Đã lập bù {$result['adjusted']} hoá đơn điều chỉnh, ".count($result['missing']).' đơn chưa có hoá đơn.');

        return $result['missing'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
