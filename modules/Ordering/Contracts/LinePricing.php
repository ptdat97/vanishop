<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts;

use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderLineDraft;

/**
 * Giá và thuế hiện tại cho hàng thêm vào đơn đã đặt (L117). Ordering định nghĩa, Checkout hiện thực vì cách tính thuế thuộc
 * Checkout (module đứng sau). Giá bán của đúng khách mua đơn, không khuyến mãi, không mã.
 */
interface LinePricing
{
    /**
     * @param  array<int, int>  $quantities  variant id => số lượng
     * @return array<int, OrderLineDraft> variant id => dòng; variant không bán được hoặc chưa có giá thì vắng
     */
    public function current(OrderData $order, array $quantities): array;
}
