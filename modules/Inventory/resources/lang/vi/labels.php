<?php

/*
| Nhãn hiển thị trong Admin (StatusBadge, Select) theo mã; mã chưa có nhãn hiển thị nguyên mã.
*/

return [
    'count_status' => ['counting' => 'Đang đếm', 'applied' => 'Đã áp dụng', 'cancelled' => 'Đã huỷ'],
    'receipt_status' => ['draft' => 'Nháp', 'received' => 'Đã nhập kho', 'cancelled' => 'Đã huỷ'],
    'bulk_action' => ['set' => 'Đặt số tồn =', 'adjust' => 'Cộng/trừ tồn', 'zero' => 'Hết hàng (đặt tồn = 0)', 'safety' => 'Đặt tồn an toàn ='],
    'import_status' => ['change' => 'Thay đổi', 'same' => 'Không đổi', 'unknown_sku' => 'Không có SKU', 'set' => 'Set không có tồn riêng', 'unknown_location' => 'Không có kho', 'external' => 'Kho do hệ thống ngoài quản lý', 'duplicate' => 'Trùng dòng trước', 'invalid' => 'Số tồn không hợp lệ'],
    'default_location' => 'Kho chính',
    'location_type' => ['warehouse' => 'Kho', 'store' => 'Cửa hàng', 'virtual' => 'Ảo (dropship, kho đối tác)'],
    'location_status' => ['active' => 'Đang dùng', 'inactive' => 'Tắt'],
    'stock_action' => ['adjust' => 'Cộng/trừ tồn', 'count' => 'Kiểm kê (đặt số đếm)', 'safety' => 'Tồn an toàn'],
    // Loại lý do khi tồn giảm mà không do bán (ReductionCause).
    'reduction_cause' => ['damaged' => 'Hỏng', 'lost' => 'Mất', 'sample' => 'Hàng mẫu, quà tặng', 'other' => 'Khác', 'count' => 'Đếm lại ra ít hơn'],
    'transfer_status' => ['pending' => 'Chờ gửi', 'shipped' => 'Đang đi đường', 'received' => 'Đã nhận', 'cancelled' => 'Đã huỷ'],
    'discrepancy' => ['external_mismatch' => 'Nguồn ngoài ≠ VaniShop', 'reserved_mismatch' => 'Hàng giữ ≠ reserved', 'reserved_off_ledger' => 'reserved lệch sổ biến động', 'on_hand_off_ledger' => 'Tồn lệch sổ biến động', 'negative_on_hand' => 'Tồn âm', 'orphan_hold' => 'Giữ hàng cho đơn đã đóng'],
    'resolution' => ['repaired' => 'Đã sửa reserved', 'applied' => 'Đã áp số nguồn', 'rejected' => 'Bị từ chối — xem ghi chú', 'settled' => 'Đã nhả / trừ kho'],
    'matrix' => ['label' => 'Tồn kho', 'on_hand' => 'Tồn ở :location', 'reason' => 'Sửa tồn trong ma trận biến thể'],
    'movement_type' => ['sync' => 'Đồng bộ', 'reserve' => 'Giữ hàng', 'release' => 'Nhả hàng', 'commit' => 'Xuất giao', 'return' => 'Hàng về kho', 'adjust' => 'Điều chỉnh', 'receive' => 'Nhập hàng', 'transfer_out' => 'Chuyển đi', 'transfer_in' => 'Chuyển đến', 'safety_stock' => 'Tồn an toàn', 'reconcile' => 'Sửa số đang giữ'],
    // Lý do dạng mã do hệ thống ghi trong sổ biến động (MovementHistory).
    'movement_reason' => ['order_cancelled' => 'Huỷ đơn', 'order_lines_cancelled' => 'Huỷ bớt sản phẩm', 'order_line_variant_changed' => 'Đổi size/màu', 'orphan_hold_released' => 'Nhả từ màn Đối soát', 'customer_return' => 'Khách trả hàng', 'returned_to_sender' => 'Hãng hoàn về', 'transfer' => 'Chuyển kho', 'safety_stock' => 'Đặt tồn an toàn', 'untracked_top_up' => 'Sản phẩm không theo dõi tồn', 'payment_timeout' => 'Quá hạn thanh toán', 'stock_unavailable_after_payment' => 'Hết hàng sau khi thanh toán'],
];
