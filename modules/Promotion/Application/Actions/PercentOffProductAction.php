<?php

declare(strict_types=1);

namespace Modules\Promotion\Application\Actions;

use Modules\Promotion\Domain\DiscountMath;
use Modules\Shared\Domain\Money\Money;

/** Giảm theo % trên từng dòng đủ điều kiện. */
final class PercentOffProductAction extends PercentOffAction
{
    public function type(): string
    {
        return 'percent_off_product';
    }

    public function label(): string
    {
        return __('promotion::texts.discount_types.percent_off_product');
    }

    public function apply(array $remaining, array $config, string $currencyCode): array
    {
        $discounts = DiscountMath::percentOff($remaining, (int) ($config['basis_points'] ?? 0));
        $max = $config['max_amount'] ?? null;

        // Giảm tối đa (0.5.109): kẹp tổng của khuyến mãi, chia lại theo tỷ trọng dòng.
        return is_int($max) && $max > 0 ? DiscountMath::capTotal($discounts, Money::of($max, $currencyCode)) : $discounts;
    }
}
