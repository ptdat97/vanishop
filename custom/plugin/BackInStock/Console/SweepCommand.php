<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Console;

use Illuminate\Console\Command;
use Plugin\BackInStock\Infrastructure\RestockNotifier;

/** Hằng giờ: báo lô kế tiếp cho SKU vẫn còn hàng, và SKU có hàng mà lần đổi tồn bị mất. Chạy lại không gửi trùng. */
final class SweepCommand extends Command
{
    protected $signature = 'vani:back-in-stock:sweep';

    protected $description = 'Báo lô khách chờ kế tiếp cho SKU đang có hàng';

    public function handle(RestockNotifier $notifier): int
    {
        $this->info("Đã đưa {$notifier->sweep()} SKU có khách chờ vào hàng đợi.");

        return self::SUCCESS;
    }
}
