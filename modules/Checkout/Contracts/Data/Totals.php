<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts\Data;

use Modules\Promotion\Contracts\Data\PromotionResult;
use Modules\Promotion\Contracts\Data\VoucherRejection;
use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;

/**
 * Kết quả cuối của totals pipeline. grandTotal = Σ line total + shipping + Σ phí (`fees`, 0.5.185). Thuế đã gồm trong giá.
 */
#[PluginApi]
final readonly class Totals
{
    /**
     * @param  list<TotalsLine>  $lines
     * @param  list<Adjustment>  $adjustments
     * @param  list<VoucherRejection>  $rejectedVouchers
     * @param  list<ShippingOption>  $shippingOptions
     * @param  list<Fee>  $fees
     */
    public function __construct(
        public string $currencyCode,
        public array $lines,
        public array $adjustments,
        public Money $subtotal,
        public Money $discount,
        public ?ShippingOption $shipping,
        public Money $tax,
        public Money $grandTotal,
        public array $rejectedVouchers,
        public ?PromotionResult $promotions = null,
        public array $shippingOptions = [],
        public array $fees = [],
    ) {}

    public function shippingFee(): Money
    {
        return $this->shipping->fee ?? Money::zero($this->currencyCode);
    }

    /** Tổng phí (đã gồm thuế); 0 khi không có phí. */
    public function feeTotal(): Money
    {
        return array_reduce($this->fees, fn (Money $carry, Fee $fee): Money => $carry->add($fee->amount), Money::zero($this->currencyCode));
    }
}
