<?php

declare(strict_types=1);

namespace Plugin\Preorder\Console;

use Illuminate\Console\Command;
use Plugin\Preorder\Application\ReceivedStock;

/**
 * Hằng giờ: trừ hàng đang về cho lần nhập kho mà listener không chạy. Chạy lại không trừ trùng.
 */
final class ReplayReceivedStockCommand extends Command
{
    protected $signature = 'vani:preorder:replay';

    protected $description = 'Trừ hàng đang về cho biến động nhập kho chưa được xét';

    public function handle(ReceivedStock $stock): int
    {
        $this->info("Đã bù {$stock->replay()} biến động nhập kho.");

        return self::SUCCESS;
    }
}
