<?php

declare(strict_types=1);

namespace Modules\Promotion\Application\Actions;

use Modules\Promotion\Contracts\MonetaryPromotionConfig;
use Modules\Promotion\Contracts\PromotionAction;

/**
 * Phần chung của các loại giảm theo %. Config: {basis_points: 1..10000 (1000 = 10%), max_amount?: tổng giảm tối đa (minor unit, 0.5.109)}.
 */
abstract class PercentOffAction implements MonetaryPromotionConfig, PromotionAction
{
    public function usesMoney(array $config): bool
    {
        return isset($config['max_amount']);
    }

    public function validateConfig(array $config): array
    {
        $bp = $config['basis_points'] ?? null;
        $errors = is_int($bp) && $bp >= 1 && $bp <= 10_000 ? [] : [__('promotion::texts.percent_off_action.discount_percentage_must_between_0')];
        $max = $config['max_amount'] ?? null;
        if ($max !== null && (! is_int($max) || $max < 1)) {
            $errors[] = __('promotion::texts.percent_off_action.max_amount_positive');
        }

        return $errors;
    }
}
