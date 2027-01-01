<?php

/*
| Nhãn hiển thị trong Admin (StatusBadge, bộ lọc, lịch sử đơn) theo mã trạng thái; mã chưa có nhãn hiển thị nguyên mã.
*/

return [
    'customer_cancellation_reasons' => [
        'changed_mind' => 'Tôi đổi ý',
        'ordered_by_mistake' => 'Tôi đặt nhầm',
        'delivery_timing' => 'Thời gian giao hàng không phù hợp',
        'other' => 'Lý do khác',
    ],
    'status_reasons' => [
        'confirmed' => ['customer_confirmed' => 'Khách đã xác nhận', 'staff_verified' => 'Nhân viên đã kiểm tra đơn', 'other' => 'Khác'],
        'processing' => ['packing_started' => 'Đã bắt đầu đóng gói', 'external_processing' => 'Đơn đang được xử lý ngoài hệ thống', 'other' => 'Khác'],
        'completed' => ['delivery_confirmed' => 'Đã xác nhận giao đủ hàng', 'store_pickup' => 'Khách đã nhận tại cửa hàng', 'external_fulfillment' => 'Đã giao ngoài hệ thống', 'other' => 'Khác'],
    ],
    'cancellation_reasons' => [
        'changed_mind' => 'Khách đổi ý',
        'ordered_by_mistake' => 'Khách đặt nhầm',
        'delivery_timing' => 'Thời gian giao hàng không phù hợp',
        'unreachable' => 'Không liên hệ được khách',
        'out_of_stock' => 'Hết hàng',
        'recreated' => 'Tạo lại đơn để thêm/đổi hàng',
        'other' => 'Khác',
    ],
    'cancellation_unclassified' => 'Chưa phân loại',
    'order_status' => ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'processing' => 'Đang xử lý', 'completed' => 'Hoàn tất', 'cancelled' => 'Đã huỷ'],
    'payment_status' => ['unpaid' => 'Chưa thanh toán', 'authorized' => 'Đã cấp phép', 'paid' => 'Đã thanh toán', 'partially_refunded' => 'Hoàn một phần', 'refunded' => 'Đã hoàn tiền', 'cod_pending' => 'COD chờ thu', 'cod_collected' => 'COD đã thu', 'failed' => 'Thất bại', 'voided' => 'Đã huỷ thanh toán'],
    'fulfillment_status' => ['unfulfilled' => 'Chưa giao', 'allocated' => 'Chờ giao hãng', 'partially_shipped' => 'Giao một phần', 'shipped' => 'Đang giao', 'delivered' => 'Đã giao', 'returned_to_sender' => 'Hoàn về'],
    'return_status' => ['none' => 'Không', 'requested' => 'Chờ duyệt', 'in_progress' => 'Đang xử lý', 'partially_returned' => 'Trả một phần', 'returned' => 'Đã trả hàng'],
    // Lịch sử đơn: lý do dạng mã do hệ thống ghi (OrderShowData::reason).
    'event_reason' => ['switched_to_cod' => 'Khách đổi sang trả khi nhận hàng', 'late_transfer' => 'Đã nhận tiền chuyển khoản sau khi đổi', 'shipments_created' => 'Đã tạo vận đơn', 'shipments_changed' => 'Theo vận đơn', 'returns_changed' => 'Theo yêu cầu đổi/trả', 'payment_captured' => 'Đã nhận tiền', 'payment_authorized' => 'Cổng đã giữ tiền', 'payment_timeout' => 'Quá hạn thanh toán', 'stock_unavailable_after_payment' => 'Hết hàng sau khi thanh toán', 'return_window_passed' => 'Hết hạn đổi trả', 'order_cancelled' => 'Đơn đã huỷ', 'exchange' => 'Đơn đổi hàng', 'staff_confirmed' => 'Xác nhận trên trang đơn', 'staff_confirmed_bulk' => 'Xác nhận hàng loạt', 'customer_confirmed_received' => 'Khách báo đã nhận hàng'],
    'event_type' => ['payment_method_changed' => 'Đổi cách thanh toán', 'fulfillment_status_changed' => 'Giao hàng', 'return_status_changed' => 'Đổi/trả', 'lines_cancelled' => 'Huỷ bớt sản phẩm', 'line_variant_changed' => 'Đổi size/màu', 'lines_added' => 'Thêm hàng', 'line_replaced' => 'Đổi sang mẫu khác', 'shipping_fee_changed' => 'Sửa phí giao', 'work_updated' => 'Cập nhật nhãn và phân công', 'status_overridden' => 'Đổi trạng thái ngoài trình tự', 'placed' => 'Đặt hàng', 'status_changed' => 'Đổi trạng thái', 'payment_status_changed' => 'Thanh toán', 'address_changed' => 'Đổi địa chỉ', 'phone_changed' => 'Sửa số điện thoại', 'note' => 'Ghi chú', 'delivery_issue_changed' => 'Sự cố giao hàng'],
    // Giai đoạn vận hành (hàng đợi việc ở danh sách đơn — OrderStage).
    'delivery_issue' => ['booking_failed' => 'Đặt vận đơn lỗi', 'failed_attempt' => 'Giao không thành công', 'returning' => 'Đang hoàn về', 'returned' => 'Đã hoàn về'],
    'stage' => ['to_confirm' => 'Cần xác nhận', 'awaiting_payment' => 'Chờ thanh toán', 'to_ship' => 'Chờ đóng gói', 'shipping' => 'Đang giao', 'issue' => 'Sự cố giao hàng', 'returns' => 'Đổi/trả', 'delivered' => 'Đã giao', 'completed' => 'Hoàn tất', 'cancelled' => 'Đã huỷ'],
    'source' => ['web' => 'Website', 'app' => 'App', 'zalo' => 'Zalo', 'admin' => 'Admin', 'pos' => 'Cửa hàng', 'exchange' => 'Đổi hàng'],
    // Trạng thái hiển thị cho khách (tính từ 4 chiều của đơn — CustomerStatus).
    'customer_status' => ['cancelled' => 'Đã huỷ', 'returning' => 'Đang đổi/trả', 'returned' => 'Đã trả hàng', 'partially_returned' => 'Đã đổi/trả một phần', 'completed' => 'Hoàn tất', 'delivered' => 'Đã giao', 'shipping' => 'Đang giao', 'delivery_failed' => 'Giao không thành công', 'awaiting_payment' => 'Chờ thanh toán', 'awaiting_confirmation' => 'Chờ xác nhận', 'preparing' => 'Đang chuẩn bị hàng'],
];
