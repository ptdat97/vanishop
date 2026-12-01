<?php

/*
 * Cấu hình mặc định của vani.shipping-flat-rate — Admin → Cài đặt (namespace vani.shipping-flat-rate) ghi đè.
 */

return [
    // Phí giao cố định (₫).
    'fee' => 30_000,

    // Miễn phí giao khi tiền hàng (sau giảm giá) >= ngưỡng; null = không miễn phí.
    'free_over' => 500_000,
];
