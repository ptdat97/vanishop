<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts\Data;

final readonly class OrderLineDraft
{
    public function __construct(
        public int $variantId,
        public string $sku,
        public string $productName,
        /** @var list<array{type: string, name: string, code: string, value: string}> tổ hợp tuỳ chọn của SKU lúc đặt (ADR-045) */
        public array $variantOptions,
        public ?string $imageUrl,
        public int $quantity,
        public int $unitAmount,
        public ?int $compareAtAmount,
        public int $subtotalAmount,
        public int $discountAmount,
        public int $totalAmount,
        public int $taxRateBp,
        public int $taxAmount,
        /** Thương hiệu của sản phẩm lúc đặt (snapshot, báo cáo theo brand). */
        public ?int $brandId = null,
        public ?string $brandName = null,
        /** @var array<string, array<string, scalar|null>> tuỳ chọn dòng theo plugin id — chụp lại, bất biến */
        public array $options = [],
        /** Product của sản phẩm (cho rule khuyến mãi theo bộ sưu tập khi tính lại sau huỷ một phần). */
        public ?int $productId = null,
        /** @var array<int, int> giảm giá của từng khuyến mãi trên dòng: promotion id => số tiền (tổng = discountAmount phần khuyến mãi) */
        public array $promotions = [],
        /** Bảng giá của giá bán lúc đặt (0.3.37) — null: đơn thay thế/không rõ. */
        public ?string $priceListCode = null,
        /** @var array{price?: array<string, mixed>, guard?: array{requested: int, allowed: int}} decision trace lúc đặt (0.5.198) → `meta.pricing_trace` */
        public array $pricingTrace = [],
        /** @var array<int, int> khuyến mãi bị kẹp trần trên dòng: promotion id => số đề xuất trước khi kẹp (0.5.199) → `meta.promotions_requested`, cùng mốc số lượng với `promotions` */
        public array $promotionsRequested = [],
        /** @var list<OrderLineComponent> món của set (`LineComponents::snapshot`, ADR-059); rỗng = SKU thường */
        public array $components = [],
    ) {}
}
