<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts;

use Modules\Ordering\Contracts\Data\OrderLineComponent;

/**
 * Service contract: chụp thành phần của SKU set (ADR-059) cho dòng đơn sắp tạo. Đọc **một lần** rồi dùng cùng kết quả cho cả
 * giữ hàng lẫn dòng đơn, để hàng giữ luôn khớp đơn dù set vừa được sửa.
 */
interface LineComponents
{
    /**
     * @param  list<int>  $variantIds
     * @return array<int, list<OrderLineComponent>> SKU set => thành phần (SKU không phải set thì không có mặt)
     */
    public function snapshot(array $variantIds): array;
}
