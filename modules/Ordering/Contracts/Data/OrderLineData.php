<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * Dòng đơn (OrderReader::lines/linesOf) — số liệu đã chốt trên đơn, theo số lượng hiện tại.
 */
#[PluginApi]
final readonly class OrderLineData
{
    public function __construct(
        public int $id,
        public int $variantId,
        public string $sku,
        public string $productName,
        public int $quantity,
        /** Thành tiền dòng sau giảm giá phân bổ — cơ sở tính tiền hoàn khi trả hàng. */
        public int $totalAmount = 0,
        /** @var list<array{type: string, name: string, code: string, value: string}> tổ hợp tuỳ chọn của SKU lúc đặt (ADR-045) */
        public array $variantOptions = [],
        public ?string $brandName = null,
        /** @var array<string, array<string, scalar|null>> */
        public array $options = [],
        /** Đơn giá lúc đặt (snapshot) — đổi hàng cùng mẫu giữ đúng giá này (0.3.32). */
        public int $unitAmount = 0,
        /** Phí hoàn được khi trả hàng của dòng (khắc tên… `refundable`, đã trừ phần huỷ) — cộng vào tiền hoàn theo tỷ lệ (0.5.185). */
        public int $refundableFeeAmount = 0,
        /** Snapshot tiền dòng (0.5.186, hoá đơn điện tử): tạm tính, giảm giá phân bổ, thuế suất, thuế đã gồm — theo số lượng hiện tại. */
        public int $subtotalAmount = 0,
        public int $discountAmount = 0,
        public int $taxRateBp = 0,
        public int $taxAmount = 0,
        /** @var list<OrderLineComponent> món của set (ADR-059); rỗng = SKU thường */
        public array $components = [],
        /** @var array{hs_code: string, origin_country: string, description: string, weight_gram: int}|null dữ liệu hải quan một đơn vị, chụp lúc đặt đơn quốc tế; null = đơn trong nước hoặc SKU thiếu dữ liệu */
        public ?array $customs = null,
        /** Ảnh món lúc đặt (URL); null = sản phẩm không có ảnh. */
        public ?string $imageUrl = null,
    ) {}

    /**
     * Hàng trong kho ứng với `$quantity` đơn vị của dòng: set → từng món, SKU thường → chính nó (ADR-059).
     *
     * @return array<int, int> variant_id => số lượng
     */
    public function stockQuantities(int $quantity): array
    {
        $perUnit = $this->components === [] ? [$this->variantId => 1] : OrderLineComponent::quantities($this->components);

        return array_map(fn (int $count): int => $count * $quantity, $perUnit);
    }
}
