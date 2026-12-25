<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Console;

use Illuminate\Console\Command;
use Plugin\ProductReviews\Infrastructure\PurchaseLedger;
use Plugin\ProductReviews\Infrastructure\ReviewSettings;

/** Nạp đơn đã giao vào sổ "đã nhận hàng": lúc mới cài plugin, và bù đơn mất event. Chạy lại không tạo trùng. */
final class BackfillCommand extends Command
{
    protected $signature = 'vani:product-reviews:backfill {--days= : Chỉ xét đơn thay đổi trong ngần này ngày (mặc định: hạn đánh giá)}';

    protected $description = 'Nạp đơn đã giao để khách đánh giá được';

    public function handle(PurchaseLedger $ledger, ReviewSettings $settings): int
    {
        $days = max(1, (int) ($this->option('days') ?? $settings->reviewWindowDays()));
        $this->info("Đã thêm {$ledger->backfill(now()->subDays($days))} dòng đơn đã giao.");

        return self::SUCCESS;
    }
}
