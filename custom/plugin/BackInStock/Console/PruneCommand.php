<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Console;

use Illuminate\Console\Command;
use Plugin\BackInStock\Infrastructure\Subscriptions;

/** Hằng ngày: đóng đăng ký chờ quá hạn, xoá email/SĐT của đăng ký đã đóng lâu. */
final class PruneCommand extends Command
{
    protected $signature = 'vani:back-in-stock:prune';

    protected $description = 'Đóng đăng ký chờ hàng quá hạn và xoá liên hệ cũ';

    public function handle(Subscriptions $subscriptions): int
    {
        $this->info("Đã đóng {$subscriptions->expire()} đăng ký quá hạn, xoá liên hệ của {$subscriptions->forgetOldContacts()} đăng ký cũ.");

        return self::SUCCESS;
    }
}
