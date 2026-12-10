<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts;

use Modules\Checkout\Contracts\Data\Totals;
use Modules\Extension\Contracts\Data\FieldDefinition;

/**
 * Trường checkout của plugin cho một lần checkout (0.5.203): đã tính theo `CheckoutFieldContext` (khách đang đăng nhập,
 * tổng tiền) và lọc theo `CheckoutFieldPolicy`. Quote/trang checkout (Storefront) và phép kiểm khi đặt hàng dùng chung.
 */
interface CheckoutFields
{
    /**
     * @return array<string, list<FieldDefinition>> plugin id → trường
     */
    public function for(Totals $totals): array;
}
