<?php

declare(strict_types=1);

namespace Modules\Promotion\Application\Actions;

use Modules\Promotion\Contracts\OrderPromotionAction;
use Modules\Promotion\Domain\DiscountMath;
use Modules\Shared\Domain\Money\Money;

final class PercentOffOrderAction extends PercentOffAction implements OrderPromotionAction
{
    public function type(): string
    {
        return 'percent_off_order';
    }

    public function label(): string
    {
        return __('promotion::texts.discount_types.percent_off_order');
    }

    public function apply(array $remaining, array $config, string $currencyCode): array
    {
        $subtotal = Money::of(array_sum(array_map(fn (Money $line): int => $line->amount, $remaining)), $currencyCode);
        $discount = $subtotal->percentage(min(10_000, max(0, (int) ($config['basis_points'] ?? 0))));
        $max = $config['max_amount'] ?? null;
        if (is_int($max) && $max > 0 && $max < $discount->amount) {
            $discount = Money::of($max, $currencyCode);
        }

        return DiscountMath::amountOff($remaining, $discount);
    }
}
