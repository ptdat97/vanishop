<?php

declare(strict_types=1);

namespace Plugin\PromotionRules\Domain\Actions;

use Modules\Promotion\Contracts\ContextualPromotionAction;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\DescribesPromotionActionConfig;
use Plugin\PromotionRules\Domain\Rules\InProductsRule;

final class BuyXGetYAction implements ContextualPromotionAction, DescribesPromotionActionConfig
{
    public function type(): string
    {
        return 'buy_x_get_y';
    }

    public function label(): string
    {
        return __('vani-promotion-rules::texts.buy_x_get_y.label');
    }

    public function configExample(): array
    {
        return ['buy_product_ids' => [12], 'buy_quantity' => 2, 'get_product_ids' => [15], 'get_quantity' => 1, 'basis_points' => 10_000, 'max_applications' => 1];
    }

    public function validateConfig(array $config): array
    {
        $errors = [];
        foreach (['buy', 'get'] as $side) {
            $ids = $config[$side.'_product_ids'] ?? null;
            if (! is_array($ids) || ! array_is_list($ids) || ! InProductsRule::validIds($ids)) {
                $errors[] = __('vani-promotion-rules::texts.buy_x_get_y.product_ids', ['field' => $side.'_product_ids']);
            }
            $quantity = $config[$side.'_quantity'] ?? null;
            if (! $this->isPositiveInteger($quantity) || $quantity > intdiv(PHP_INT_MAX, 2)) {
                $errors[] = __('vani-promotion-rules::texts.buy_x_get_y.quantity', ['field' => $side.'_quantity']);
            }
        }
        $basisPoints = $config['basis_points'] ?? null;
        if (! $this->isPositiveInteger($basisPoints) || $basisPoints > 10_000) {
            $errors[] = __('vani-promotion-rules::texts.buy_x_get_y.basis_points');
        }
        if (isset($config['max_applications']) && ! $this->isPositiveInteger($config['max_applications'])) {
            $errors[] = __('vani-promotion-rules::texts.buy_x_get_y.quantity', ['field' => 'max_applications']);
        }

        return $errors;
    }

    public function apply(array $remaining, array $config, string $currencyCode): array
    {
        return [];
    }

    public function applyInContext(PromotionContext $context, array $remaining, array $config): array
    {
        if ($this->validateConfig($config) !== []) {
            return [];
        }

        /** @var array{buy_product_ids: list<int>, get_product_ids: list<int>, buy_quantity: int, get_quantity: int, basis_points: int, max_applications?: int} $config */
        $buyIds = array_fill_keys($config['buy_product_ids'], true);
        $getIds = array_fill_keys($config['get_product_ids'], true);
        $buyQuantity = $config['buy_quantity'];
        $getQuantity = $config['get_quantity'];

        $buyUnits = $getUnits = $distinctUnits = 0;
        $rewards = [];
        foreach ($context->lines as $line) {
            if (! isset($remaining[$line->key]) || $line->quantity <= 0) {
                continue;
            }

            $buy = isset($buyIds[$line->productId]);
            $get = isset($getIds[$line->productId]);
            if ($buy || $get) {
                $distinctUnits += $line->quantity;
            }
            if ($buy) {
                $buyUnits += $line->quantity;
            }
            if ($get) {
                $getUnits += $line->quantity;
                $rewards[] = $line;
            }
        }

        // Một đơn vị trong giao của hai nhóm chỉ được dùng cho một vai trò.
        $applications = min(
            intdiv($buyUnits, $buyQuantity),
            intdiv($getUnits, $getQuantity),
            intdiv($distinctUnits, $buyQuantity + $getQuantity),
            $config['max_applications'] ?? PHP_INT_MAX,
        );
        $rewardUnits = $applications * $getQuantity;
        $overlapAvailable = $buyUnits - $applications * $buyQuantity;

        usort($rewards, fn (mixed $a, mixed $b): int => [$a->unitPrice->amount, $a->key] <=> [$b->unitPrice->amount, $b->key]);
        $discounts = [];
        foreach ($rewards as $line) {
            if ($rewardUnits === 0) {
                break;
            }

            $overlap = isset($buyIds[$line->productId]);
            $quantity = min($rewardUnits, $line->quantity, $overlap ? $overlapAvailable : $rewardUnits);
            if ($quantity === 0) {
                continue;
            }

            $rewardUnits -= $quantity;
            if ($overlap) {
                $overlapAvailable -= $quantity;
            }

            [$eligibleAmount] = $remaining[$line->key]->allocate([$quantity, $line->quantity - $quantity]);
            $discounts[$line->key] = $eligibleAmount->percentage($config['basis_points']);
        }

        return $discounts;
    }

    private function isPositiveInteger(mixed $value): bool
    {
        return is_int($value) && $value > 0;
    }
}
