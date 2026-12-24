<?php

declare(strict_types=1);

namespace Modules\Cart\Contracts\Data;

use Modules\Catalog\Contracts\Data\SellableVariant;
use Modules\Pricing\Contracts\Data\PriceDecision;
use Modules\Shared\Domain\Money\Money;

/**
 * Dòng giỏ đã ghép giá hiện tại và tình trạng hàng. Không chứa số tồn chính xác.
 */
final readonly class CartLineView
{
    public const string ISSUE_UNAVAILABLE = 'unavailable';

    public const string ISSUE_INSUFFICIENT_STOCK = 'insufficient_stock';

    public const string ISSUE_PRICE_CHANGED = 'price_changed';

    /** Đi kèm `unavailable`: SKU đang bán nhưng chưa có giá ở tiền tệ của giỏ (ADR-061 §3). */
    public const string ISSUE_NOT_IN_MARKET = 'not_in_market';

    /**
     * @param  SellableVariant|null  $variant  null khi sản phẩm đã ngừng bán/ẩn
     * @param  list<string>  $issues
     */
    public function __construct(
        public int $id,
        public int $variantId,
        public int $quantity,
        public ?SellableVariant $variant,
        public ?Money $unitPrice,
        public ?Money $compareAt,
        public ?Money $snapshotPrice,
        public ?Money $lineTotal,
        public array $issues,
        /** @var array<string, array<string, scalar|null>> tuỳ chọn theo plugin id (CartLineOption) */
        public array $options = [],
        /** Bảng giá cho giá bán hiện tại (0.3.37) — lưu vào dòng đơn để biết món hưởng giá sale/thành viên nào. */
        public ?string $priceListCode = null,
        /** Chọn để thanh toán (0.3.64); dòng `unavailable` luôn false. */
        public bool $selected = true,
        /** Vì sao có giá bán này (0.5.198) — đi tiếp vào totals pipeline và dòng đơn. */
        public ?PriceDecision $priceDecision = null,
    ) {}

    public function blocksCheckout(): bool
    {
        return array_intersect($this->issues, [self::ISSUE_UNAVAILABLE, self::ISSUE_INSUFFICIENT_STOCK]) !== [];
    }
}
