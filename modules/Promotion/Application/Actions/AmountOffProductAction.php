<?php

declare(strict_types=1);

namespace Modules\Promotion\Application\Actions;

use Modules\Promotion\Contracts\ContextualPromotionAction;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\DescribesPromotionActionConfig;
use Modules\Shared\Domain\Money\Money;

final class AmountOffProductAction extends AmountOffAction implements ContextualPromotionAction, DescribesPromotionActionConfig
{
    public function type(): string
    {
        return 'amount_off_product';
    }

    public function label(): string
    {
        return __('promotion::texts.discount_types.amount_off_product');
    }

    public function configExample(): array
    {
        return ['amount' => 50_000];
    }

    public function apply(array $remaining, array $config, string $currencyCode): array
    {
        return [];
    }

    public function applyInContext(PromotionContext $context, array $remaining, array $config): array
    {
        $amount = $config['amount'] ?? 0;
        $discounts = [];
        foreach ($context->lines as $line) {
            $balance = $remaining[$line->key] ?? null;
            if ($balance === null || $line->quantity <= 0 || ! is_int($amount) || $amount <= 0) {
                continue;
            }

            $discounts[$line->key] = $amount > intdiv($balance->amount, $line->quantity)
                ? $balance
                : Money::of($amount, $context->currencyCode)->multiply($line->quantity);
        }

        return $discounts;
    }
}
