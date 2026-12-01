<?php

/*
 * Cấu hình mặc định của vani.cod — Admin → Cài đặt (namespace vani.cod) ghi đè.
 */

return [
    // Đơn COD tối đa (₫); null = không giới hạn.
    'max_amount' => 20_000_000,

    // Tự xác nhận đơn COD sau khi đặt. Mặc định tắt (ADR-046): nhân viên gọi/nhắn xác nhận mọi đơn COD.
    // Bật (= xác nhận mọi đơn) chỉ khi chưa chọn "Tự xác nhận đơn COD" trong Admin → Cài đặt.
    'auto_confirm' => false,
];
