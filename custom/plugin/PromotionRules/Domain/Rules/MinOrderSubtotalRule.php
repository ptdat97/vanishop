<?php

declare(strict_types=1);

namespace Plugin\PromotionRules\Domain\Rules;

use Modules\Promotion\Contracts\CartContentRule;
use Modules\Promotion\Contracts\Data\Eligibility;
use Modules\Promotion\Contracts\Data\Ineligibility;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\ExplainsIneligibility;
use Modules\Promotion\Contracts\MonetaryPromotionConfig;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;

/**
 * Rule: giá trị giỏ hàng (tổng tiền các dòng ứng viên) phải đạt tối thiểu min_subtotal.
 * Cấu hình: {"min_subtotal": 500000, "basis": "after_discount"}
 * `basis` (0.5.4): `after_discount` (mặc định) — trừ phần đã giảm trước khuyến mãi này (khuyến mãi xét trước, giảm tiền hàng
 * khi là ưu đãi phí giao), đúng số khách trả; `before_discount` — thành tiền trước mọi giảm giá dòng.
 */
final class MinOrderSubtotalRule implements CartContentRule, ExplainsIneligibility, MonetaryPromotionConfig
{
    public const string TYPE = 'min_order_subtotal';

    public const string AFTER_DISCOUNT = 'after_discount';

    public const string BEFORE_DISCOUNT = 'before_discount';

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return __('vani-promotion-rules::texts.min_order_subtotal_rule.minimum_order_value');
    }

    public function validateConfig(array $config): array
    {
        $errors = [];
        $min = $config['min_subtotal'] ?? null;
        if (! is_numeric($min) || (int) $min <= 0) {
            $errors[] = __('vani-promotion-rules::texts.min_order_subtotal_rule.min_subtotal_must_positive_number');
        }
        if (isset($config['basis']) && ! in_array($config['basis'], [self::AFTER_DISCOUNT, self::BEFORE_DISCOUNT], true)) {
            $errors[] = __('vani-promotion-rules::texts.min_order_subtotal_rule.basis_invalid');
        }

        return $errors;
    }

    public function usesMoney(array $config): bool
    {
        return true;
    }

    public function explain(PromotionContext $context, array $config, Eligibility $candidates): ?Ineligibility
    {
        $shortfall = (int) ($config['min_subtotal'] ?? 0) - $this->candidateSubtotal($context, $candidates, $config);
        if ($shortfall <= 0) {
            return null;
        }
        $money = Money::of($shortfall, $context->currencyCode);

        return new Ineligibility(__('vani-promotion-rules::texts.min_order_subtotal_rule.buy_more', ['amount' => app(MoneyFormatter::class)->format($money)]), $money);
    }

    public function evaluate(PromotionContext $context, array $config, Eligibility $candidates): Eligibility
    {
        $threshold = (int) ($config['min_subtotal'] ?? 0);
        if ($threshold <= 0) {
            return $candidates;
        }

        return $this->candidateSubtotal($context, $candidates, $config) >= $threshold ? $candidates : Eligibility::none();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function candidateSubtotal(PromotionContext $context, Eligibility $candidates, array $config): int
    {
        $afterDiscount = ($config['basis'] ?? self::AFTER_DISCOUNT) === self::AFTER_DISCOUNT;
        $subtotal = 0;
        foreach ($candidates->keys as $key) {
            $line = $context->line($key);
            if ($line !== null) {
                $subtotal += $line->subtotal->amount - ($afterDiscount ? $context->priorDiscount($key)->amount : 0);
            }
        }

        return $subtotal;
    }
}
