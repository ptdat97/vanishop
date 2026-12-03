<?php

/*
 * Cấu hình mặc định của vani.shipping-flat-rate — Admin → Cài đặt (namespace vani.shipping-flat-rate) ghi đè.
 */

return [
    // Phí giao cố định (₫).
    'fee' => (int) env('VANI_SHIPPING_FLAT_FEE', 30_000),

    // Miễn phí giao khi tiền hàng (sau giảm giá) >= ngưỡng; để trống = không miễn phí.
    'free_over' => in_array(env('VANI_SHIPPING_FREE_OVER', 500_000), [null, ''], true) ? null : (int) env('VANI_SHIPPING_FREE_OVER', 500_000),
];
