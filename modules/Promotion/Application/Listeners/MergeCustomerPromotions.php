<?php

declare(strict_types=1);

namespace Modules\Promotion\Application\Listeners;

use Modules\Customer\Events\CustomerMerged;
use Modules\Promotion\Application\PromotionUsageLedger;

/**
 * Gộp hồ sơ khách (L75): chuyển voucher riêng và cộng lượt đã dùng mỗi khách từ hồ sơ bị gộp sang hồ sơ được giữ.
 */
final class MergeCustomerPromotions
{
    public function __construct(private readonly PromotionUsageLedger $ledger) {}

    public function handle(CustomerMerged $event): void
    {
        if ($event->sourceId === $event->targetId) {
            return;
        }

        $this->ledger->mergeCustomer($event->sourceId, $event->targetId);
    }
}
