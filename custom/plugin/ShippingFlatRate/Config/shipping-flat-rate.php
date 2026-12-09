<?php

/*
 * Cấu hình mặc định của vani.shipping-flat-rate — Admin → Cài đặt (namespace vani.shipping-flat-rate) ghi đè.
 * Miễn phí giao theo ngưỡng: khuyến mãi tự động "Miễn phí vận chuyển" (vani.promotion-rules), không cấu hình ở đây (1.3.0).
 */

return [
    // Phí giao cố định (₫).
    'fee' => (int) env('VANI_SHIPPING_FLAT_FEE', 30_000),
];
