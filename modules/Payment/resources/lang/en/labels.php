<?php

/*
| Nhãn hiển thị trong Admin (StatusBadge, Select) theo mã; mã chưa có nhãn hiển thị nguyên mã.
*/

return [
    'payment_status' => ['pending' => 'Awaiting payment', 'authorized' => 'Authorized', 'paid' => 'Paid', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'expired' => 'Expired', 'partially_refunded' => 'Partially refunded', 'refunded' => 'Full refund'],
    // Lý do hoàn tiền dạng mã do hệ thống ghi (PaymentLabels::refundReason).
    'refund_reason' => ['order_shipping_fee_changed' => 'Shipping fee changed', 'return' => 'Return/exchange', 'order_cancelled' => 'Order cancelled', 'order_lines_cancelled' => 'Items cancelled', 'duplicate_payment' => 'Customer paid twice', 'late_payment_after_cancel' => 'Payment arrived after cancellation', 'payment_timeout' => 'Payment expired', 'stock_unavailable_after_payment' => 'Out of stock after payment'],
    'reconciliation_source' => ['payment' => 'Payment gateway', 'cod_statement' => 'COD statement'],
];
