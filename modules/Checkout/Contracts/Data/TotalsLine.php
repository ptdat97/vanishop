<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts\Data;

use Modules\Pricing\Contracts\Data\PriceDecision;
use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Domain\Weight\Weight;

/**
 * Một dòng trong totals pipeline. `discount` là độ lớn (>= 0) đã phân bổ về dòng; `tax` là thuế ĐÃ GỒM trong total().
 * Plugin (hook `vani.service.checkout.totals`, 0.5.204) đọc dòng và đổi giảm giá bằng `withDiscount()` rồi
 * `TotalsContext::withLines()` — tổng đơn tính từ dòng, `Adjustment` chỉ để truy vết.
 */
#[PluginApi]
final readonly class TotalsLine
{
    public function __construct(
        public int $key,
        public int $variantId,
        public ?int $brandId,
        public int $productId,
        public string $sku,
        public string $name,
        /** @var list<array{type: string, name: string, code: string, value: string}> tổ hợp tuỳ chọn của SKU (ADR-045) — chụp vào dòng đơn */
        public array $variantOptions,
        public ?string $imageUrl,
        public int $quantity,
        public Money $unitPrice,
        public ?Money $compareAt,
        public Money $subtotal,
        public Money $discount,
        public int $taxRateBp = 0,
        public ?Money $tax = null,
        public ?string $brandName = null,
        /** @var array<string, array<string, scalar|null>> tuỳ chọn dòng theo plugin id (CartLineOption) */
        public array $options = [],
        /** Bảng giá của giá bán (0.3.37), lưu vào dòng đơn. */
        public ?string $priceListCode = null,
        /** Khối lượng một sản phẩm (gram, 0.3.73) — phí ship theo khối lượng; null = chưa nhập. */
        public ?int $weightGram = null,
        /** Vì sao có giá bán này (0.5.198), chụp vào dòng đơn. */
        public ?PriceDecision $priceDecision = null,
        /** Giảm giá dòng trước khi chốt chặn (guard 790) cắt; null = không bị cắt (0.5.198, decision trace). */
        public ?Money $requestedDiscount = null,
    ) {}

    /**
     * Khối lượng cả dòng; dòng chưa nhập khối lượng tính 0 (xem TotalsContext::missingWeight()).
     */
    public function weight(): Weight
    {
        return $this->weightGram === null ? Weight::zero() : Weight::grams($this->weightGram)->multiply($this->quantity);
    }

    public function total(): Money
    {
        return $this->subtotal->subtract($this->discount);
    }

    /**
     * Giảm giá mới của dòng; xoá dấu "đã bị chốt chặn cắt" (bước sau tính lại từ đầu).
     */
    public function withDiscount(Money $discount): self
    {
        return new self($this->key, $this->variantId, $this->brandId, $this->productId, $this->sku, $this->name, $this->variantOptions,
            $this->imageUrl, $this->quantity, $this->unitPrice, $this->compareAt, $this->subtotal, $discount, $this->taxRateBp, $this->tax, $this->brandName, $this->options, $this->priceListCode, $this->weightGram,
            $this->priceDecision);
    }

    /**
     * Chốt chặn cắt giảm giá về `$allowed`, giữ lại số đã đề xuất để giải thích (decision trace).
     */
    public function withClampedDiscount(Money $allowed): self
    {
        return new self($this->key, $this->variantId, $this->brandId, $this->productId, $this->sku, $this->name, $this->variantOptions,
            $this->imageUrl, $this->quantity, $this->unitPrice, $this->compareAt, $this->subtotal, $allowed, $this->taxRateBp, $this->tax, $this->brandName, $this->options, $this->priceListCode, $this->weightGram,
            $this->priceDecision, $this->requestedDiscount ?? $this->discount);
    }

    public function withTax(int $rateBp, Money $tax): self
    {
        return new self($this->key, $this->variantId, $this->brandId, $this->productId, $this->sku, $this->name, $this->variantOptions,
            $this->imageUrl, $this->quantity, $this->unitPrice, $this->compareAt, $this->subtotal, $this->discount, $rateBp, $tax, $this->brandName, $this->options, $this->priceListCode, $this->weightGram,
            $this->priceDecision, $this->requestedDiscount);
    }
}
