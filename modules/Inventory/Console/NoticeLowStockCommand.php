<?php

declare(strict_types=1);

namespace Modules\Inventory\Console;

use Illuminate\Console\Command;
use Modules\Inventory\Application\LowStockNotices;

final class NoticeLowStockCommand extends Command
{
    protected $signature = 'vani:inventory:notice-low-stock';

    protected $description = 'Tìm SKU vừa sắp hết hoặc hết hàng để báo nhân viên (mỗi SKU một lần; chạy lại an toàn)';

    public function handle(LowStockNotices $notices): int
    {
        $this->info('SKU vừa sắp hết hoặc hết hàng: '.$notices->scan().'.');

        return self::SUCCESS;
    }
}
