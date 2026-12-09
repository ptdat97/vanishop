<?php

declare(strict_types=1);

namespace Modules\Promotion\Tests\Fixtures;

use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\ShippingPromotionAction;
use Modules\Shared\Domain\Money\Money;

/**
 * Giảm phí giao `amount` (không cấu hình = miễn phí toàn bộ) — action phí giao của test Core (action thật ở plugin).
 */
final class ShippingOffFixtureAction implements ShippingPromotionAction
{
    public function type(): string
    {
        return 'fixture_shipping_off';
    }

    public function label(): string
    {
        return 'Giảm phí giao';
    }

    public function validateConfig(array $config): array
    {
        return [];
    }

    public function apply(array $remaining, array $config, string $currencyCode): array
    {
        return [];
    }

    public function applyToShipping(PromotionContext $context, Money $remainingFee, array $config): Money
    {
        return isset($config['amount']) ? Money::of(min((int) $config['amount'], $remainingFee->amount), $remainingFee->currency) : $remainingFee;
    }
}
