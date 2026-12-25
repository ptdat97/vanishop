<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Console;

use Illuminate\Console\Command;
use Plugin\ProductReviews\Infrastructure\ReviewInvitations;

/** Hằng giờ: mời đánh giá các đơn tới hạn. */
final class InviteCommand extends Command
{
    protected $signature = 'vani:product-reviews:invite';

    protected $description = 'Gửi tin mời đánh giá cho đơn đã giao';

    public function handle(ReviewInvitations $invitations): int
    {
        $this->info("Đã mời đánh giá {$invitations->sendDue()} đơn.");

        return self::SUCCESS;
    }
}
