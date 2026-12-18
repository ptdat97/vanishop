<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts\Data;

/**
 * `$components` khác rỗng: `$variantId` là SKU set (ADR-059), hàng giữ/nhả là các SKU thành phần — lấy từ bản chụp trên dòng
 * đơn, không đọc lại cấu hình set hiện tại.
 */
final readonly class ReservationLine
{
    /**
     * @param  array<int, int>  $components  SKU thành phần => số lượng trong một set
     */
    public function __construct(
        public int $variantId,
        public int $quantity,
        public array $components = [],
    ) {}
}
