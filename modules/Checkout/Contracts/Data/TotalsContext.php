<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts\Data;

use Modules\Promotion\Contracts\Data\PromotionResult;
use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Domain\Weight\Weight;

/**
 * Trạng thái bất biến chạy qua các TotalsCalculator. Mỗi calculator trả bản mới qua with*().
 */
#[PluginApi]
final readonly class TotalsContext
{
    /**
     * @param  list<TotalsLine>  $lines
     * @param  list<Adjustment>  $adjustments
     * @param  list<string>  $voucherCodes
     * @param  array<string, mixed>|null  $shippingAddress
     * @param  array<string, mixed>  $attributes
     * @param  list<ShippingOption>  $shippingOptions
     * @param  list<Fee>  $fees  phí cộng vào tổng đơn (bước `fees`, FeeProvider)
     */
    public function __construct(
        public ?int $customerId,
        public string $currencyCode,
        public array $lines,
        public array $adjustments,
        public array $voucherCodes,
        public ?string $shippingMethod,
        public ?array $shippingAddress,
        public int $now,
        public ?ShippingOption $shipping = null,
        public ?PromotionResult $promotions = null,
        public array $attributes = [],
        public array $shippingOptions = [],
        public array $fees = [],
    ) {}

    /**
     * @param  list<TotalsLine>  $lines
     */
    public function withLines(array $lines): self
    {
        return new self($this->customerId, $this->currencyCode, $lines, $this->adjustments, $this->voucherCodes,
            $this->shippingMethod, $this->shippingAddress, $this->now, $this->shipping, $this->promotions, $this->attributes, $this->shippingOptions, $this->fees);
    }

    public function withAdjustment(Adjustment $adjustment): self
    {
        return new self($this->customerId, $this->currencyCode, $this->lines, [...$this->adjustments, $adjustment], $this->voucherCodes,
            $this->shippingMethod, $this->shippingAddress, $this->now, $this->shipping, $this->promotions, $this->attributes, $this->shippingOptions, $this->fees);
    }

    /** @param  list<ShippingOption>|null  $options */
    public function withShipping(?ShippingOption $shipping, ?array $options = null): self
    {
        return new self($this->customerId, $this->currencyCode, $this->lines, $this->adjustments, $this->voucherCodes,
            $this->shippingMethod, $this->shippingAddress, $this->now, $shipping, $this->promotions, $this->attributes, $options ?? $this->shippingOptions, $this->fees);
    }

    /**
     * Thêm/ghi đè thuộc tính ngữ cảnh cho khuyến mãi (0.5.130).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function withAttributes(array $attributes): self
    {
        return new self($this->customerId, $this->currencyCode, $this->lines, $this->adjustments, $this->voucherCodes,
            $this->shippingMethod, $this->shippingAddress, $this->now, $this->shipping, $this->promotions, [...$this->attributes, ...$attributes], $this->shippingOptions, $this->fees);
    }

    /**
     * @param  list<string>  $voucherCodes
     */
    public function withVoucherCodes(array $voucherCodes): self
    {
        return new self($this->customerId, $this->currencyCode, $this->lines, $this->adjustments, $voucherCodes,
            $this->shippingMethod, $this->shippingAddress, $this->now, $this->shipping, $this->promotions, $this->attributes, $this->shippingOptions, $this->fees);
    }

    public function withPromotions(PromotionResult $promotions): self
    {
        return new self($this->customerId, $this->currencyCode, $this->lines, $this->adjustments, $this->voucherCodes,
            $this->shippingMethod, $this->shippingAddress, $this->now, $this->shipping, $promotions, $this->attributes, $this->shippingOptions, $this->fees);
    }

    /**
     * @param  list<Fee>  $fees
     */
    public function withFees(array $fees): self
    {
        return new self($this->customerId, $this->currencyCode, $this->lines, $this->adjustments, $this->voucherCodes,
            $this->shippingMethod, $this->shippingAddress, $this->now, $this->shipping, $this->promotions, $this->attributes, $this->shippingOptions, $fees);
    }

    /** Tổng phí (đã gồm thuế). */
    public function feesTotal(): Money
    {
        $total = $this->money(0);
        foreach ($this->fees as $fee) {
            $total = $total->add($fee->amount);
        }

        return $total;
    }

    public function money(int $amount): Money
    {
        return Money::of($amount, $this->currencyCode);
    }

    /**
     * Khối lượng hàng sẽ giao (gram, §3.10-2): tổng các dòng của đơn — chỉ dòng giỏ đã chọn. Cho ShippingRateProvider.
     */
    public function weight(): Weight
    {
        $weight = Weight::zero();
        foreach ($this->lines as $line) {
            $weight = $weight->add($line->weight());
        }

        return $weight;
    }

    /** Có dòng không có khối lượng (SKU của Catalog đã dùng khối lượng mặc định của cửa hàng — chỉ còn dòng do plugin dựng) → weight() thấp hơn thực tế. */
    public function missingWeight(): bool
    {
        foreach ($this->lines as $line) {
            if ($line->weightGram === null) {
                return true;
            }
        }

        return false;
    }

    public function linesTotal(): Money
    {
        $total = $this->money(0);
        foreach ($this->lines as $line) {
            $total = $total->add($line->total());
        }

        return $total;
    }
}
