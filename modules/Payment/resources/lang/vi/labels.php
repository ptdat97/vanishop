<?php

/*
| Nhãn hiển thị trong Admin (StatusBadge, Select) theo mã; mã chưa có nhãn hiển thị nguyên mã.
*/

return [
    'payment_status' => ['pending' => 'Chờ thanh toán', 'authorized' => 'Đã giữ tiền', 'paid' => 'Đã thu', 'failed' => 'Thất bại', 'cancelled' => 'Đã huỷ', 'expired' => 'Hết hạn', 'partially_refunded' => 'Hoàn một phần', 'refunded' => 'Hoàn toàn bộ'],
    // Lý do hoàn tiền dạng mã do hệ thống ghi (PaymentLabels::refundReason).
    'refund_reason' => ['order_shipping_fee_changed' => 'Sửa phí giao', 'return' => 'Đổi/trả', 'order_cancelled' => 'Huỷ đơn', 'order_lines_cancelled' => 'Huỷ bớt sản phẩm', 'duplicate_payment' => 'Khách trả tiền hai lần', 'late_payment_after_cancel' => 'Tiền về sau khi đơn đã huỷ', 'payment_timeout' => 'Quá hạn thanh toán', 'stock_unavailable_after_payment' => 'Hết hàng sau khi thanh toán'],
    'reconciliation_source' => ['payment' => 'Cổng thanh toán', 'cod_statement' => 'Bảng kê COD'],
];
