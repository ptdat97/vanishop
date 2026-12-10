<?php

declare(strict_types=1);

namespace Modules\Promotion\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;

#[PluginApi]
final readonly class PromotionResult
{
    /** Khuyến mãi tự động đủ điều kiện nhưng mọi dòng đã chạm trần giảm của cửa hàng → giảm 0, bỏ qua (0.5.199). */
    public const string SKIPPED_DISCOUNT_CAP = 'discount_cap';

    /** Khuyến mãi tự động đủ điều kiện nhưng ngân sách còn lại không đủ cho mức giảm (0.5.199). */
    public const string SKIPPED_BUDGET_EXHAUSTED = 'budget_exhausted';

    /**
     * @param  list<AppliedPromotion>  $applied
     * @param  list<VoucherRejection>  $rejectedVouchers
     * @param  list<PromotionHint>  $hints  (0.5.193) khuyến mãi tự động chưa đạt, kèm số tiền còn thiếu
     * @param  list<array{promotion_id: int, name: string, reason: string, requested_amount: int}>  $skipped  (0.5.199) khuyến mãi tự
     *                                                                                                        đủ điều kiện nhưng không áp (SKIPPED_*) — decision trace; mã giảm giá bị bỏ qua vẫn nằm ở `rejectedVouchers`
     */
    public function __construct(
        public array $applied,
        public array $rejectedVouchers,
        public array $hints = [],
        public array $skipped = [],
    ) {}

    /**
     * Gợi ý gần đạt nhất theo đích (`PromotionHint::TARGET_*`) — số tiền còn thiếu nhỏ nhất; null khi không có.
     */
    public function nearestHint(string $target): ?PromotionHint
    {
        $nearest = null;
        foreach ($this->hints as $hint) {
            if ($hint->target === $target && ($nearest === null || $hint->shortfall->lessThan($nearest->shortfall))) {
                $nearest = $hint;
            }
        }

        return $nearest;
    }

    /**
     * @return array<int, int> khoá dòng => tổng giảm (minor unit)
     */
    public function discountByLine(): array
    {
        $totals = [];
        foreach ($this->applied as $promotion) {
            foreach ($promotion->lineDiscounts as $key => $discount) {
                $totals[$key] = ($totals[$key] ?? 0) + $discount->amount;
            }
        }

        return $totals;
    }

    public function total(string $currencyCode): Money
    {
        return Money::of(array_sum($this->discountByLine()), $currencyCode)->add($this->shippingDiscount($currencyCode));
    }

    public function shippingDiscount(string $currencyCode): Money
    {
        $total = Money::zero($currencyCode);
        foreach ($this->applied as $promotion) {
            if ($promotion->shippingDiscount !== null) {
                $total = $total->add($promotion->shippingDiscount);
            }
        }

        return $total;
    }
}
