<?php

/*
| Nhãn hiển thị trong Admin (StatusBadge, Select) theo mã; mã chưa có nhãn hiển thị nguyên mã.
*/

return [
    'shipment_status' => ['pending_booking' => 'Chờ đặt vận đơn', 'booking_failed' => 'Đặt lỗi', 'created' => 'Đã có mã', 'picked_up' => 'Đã bàn giao hãng', 'in_transit' => 'Đang vận chuyển', 'out_for_delivery' => 'Đang giao', 'failed_attempt' => 'Giao không thành công', 'delivered' => 'Đã giao', 'returning' => 'Đang hoàn', 'returned' => 'Đã hoàn về', 'cancelled' => 'Đã huỷ'],
    'shipment_queue' => ['to_book' => 'Chờ đặt hãng', 'to_hand_over' => 'Chờ bàn giao', 'in_transit' => 'Đang giao', 'failed_attempt' => 'Giao không thành', 'returning' => 'Đang hoàn', 'delivered' => 'Đã giao', 'returned' => 'Đã hoàn về', 'cancelled' => 'Đã huỷ'],
    'tracking_import_status' => ['change' => 'Sẽ ghi mã', 'same' => 'Đã có mã này', 'invalid' => 'Mã vận đơn không hợp lệ', 'unknown_order' => 'Không có đơn', 'no_shipment' => 'Đơn không có vận đơn chờ mã', 'taken' => 'Mã đã dùng cho vận đơn khác', 'duplicate' => 'Trùng dòng trước'],
    'cod_statement_status' => ['returned' => 'Kiện hoàn — ghi phí', 'returned_no_fee' => 'Kiện hoàn, không có phí', 'fee_only' => 'Chỉ bổ sung phí hãng', 'fee_conflict' => 'Phí khác số đã ghi', 'ambiguous' => 'Mã vận đơn trùng giữa các hãng', 'matched' => 'Khớp', 'amount_mismatch' => 'Lệch tiền', 'not_found' => 'Không có vận đơn', 'not_delivered' => 'Vận đơn chưa giao', 'already' => 'Đã đối soát trước đó', 'duplicate' => 'Lặp trong file', 'invalid' => 'Số tiền không đọc được', 'header_missing' => 'Thiếu cột mã vận đơn / tiền thu hộ'],
];
