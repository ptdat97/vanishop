<?php

declare(strict_types=1);

namespace Plugin\ProductViews\Console;

use Illuminate\Console\Command;
use Plugin\ProductViews\Infrastructure\ViewCounter;

/**
 * Ghi lượt xem đang đếm trong cache xuống `plg_product_views_stats` (mỗi phút); `--compact`: gộp dữ liệu theo giờ cũ hơn
 * 30 ngày thành theo ngày (hằng đêm). Chạy lại an toàn.
 */
final class FlushViewsCommand extends Command
{
    protected $signature = 'vani:product-views:flush {--compact : Gộp dữ liệu theo giờ cũ hơn 30 ngày thành theo ngày}';

    protected $description = 'Ghi lượt xem sản phẩm từ cache xuống DB (plugin vani.product-views)';

    public function handle(ViewCounter $views): int
    {
        if ($this->option('compact')) {
            $this->info(__('vani-product-views::texts.flush_views_command.compacted', ['count' => $views->compact()]));

            return self::SUCCESS;
        }
        $this->info(__('vani-product-views::texts.flush_views_command.flushed', ['count' => $views->flush()]));

        return self::SUCCESS;
    }
}
