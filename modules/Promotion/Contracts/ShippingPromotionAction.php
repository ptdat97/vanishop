<?php

declare(strict_types=1);

namespace Modules\Promotion\Contracts;

use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;

/**
 * Action dùng cùng tag với PromotionAction, chạy sau khi Checkout chọn phương thức giao.
 * Core kẹp kết quả theo phí giao còn lại và ghi nhận lượt dùng, ngân sách như ưu đãi tiền hàng.
 */
#[PluginApi]
interface ShippingPromotionAction extends PromotionAction
{
    /** @param array<string, mixed> $config */
    public function applyToShipping(PromotionContext $context, Money $remainingFee, array $config): Money;
}
