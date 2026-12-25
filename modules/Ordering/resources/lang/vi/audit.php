<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'order.confirmed' => 'Xác nhận đơn',
        'order.completed' => 'Hoàn tất đơn',
        'order.cancelled' => 'Huỷ đơn',
        'order.address_changed' => 'Sửa địa chỉ giao',
        'order.phone_changed' => 'Sửa số điện thoại của đơn',
        'order.lines_cancelled' => 'Huỷ bớt sản phẩm',
        'order.line_variant_changed' => 'Đổi size/màu',
        'order.lines_added' => 'Thêm sản phẩm vào đơn',
        'order.line_replaced' => 'Đổi sang mẫu khác',
        'order.shipping_fee_changed' => 'Sửa phí giao',
        'order.status_action' => 'Bấm thao tác trạng thái đơn',
        'order.status_overridden' => 'Ép trạng thái đơn',
        'orders.exported' => 'Xuất danh sách đơn',
        'orders.work_updated' => 'Sửa việc xử lý đơn',
    ],
    'subjects' => [
        'order' => 'Đơn hàng',
    ],
    'fields' => [
        'added_labels' => 'Nhãn việc thêm',
        'removed_labels' => 'Nhãn việc bỏ',
        'by' => 'Người làm',
        'cancellation' => 'Lần huỷ',
        'order_line_id' => 'Dòng đơn',
        'line_id' => 'Dòng đơn',
        'new_line_id' => 'Dòng mới',
        'promotion_clawback' => 'Thu hồi ưu đãi',
        'mode' => 'Kiểu xuất',
        'filters' => 'Bộ lọc',
        'contacts' => 'Có thông tin liên hệ',
    ],
];
