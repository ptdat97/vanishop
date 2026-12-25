<?php

return [
    'unsubscribe_footer' => 'Không muốn nhận email ưu đãi nữa? Huỷ nhận tin tại: :url',
    'saved' => 'Đã lưu mẫu tin.',
    'deleted' => 'Đã xoá mẫu tin.',
    'stale' => 'Mẫu tin đã được người khác cập nhật. Vui lòng tải lại trang.',
    'duplicate' => 'Đã có mẫu tin cho loại tin, kênh và ngôn ngữ này.',
    'empty' => 'Cần nội dung (hoặc tham số của kênh, vd. ZNS template_id).',
    'subject_required' => 'Email cần tiêu đề.',
    'import_duties_note' => 'Tổng tiền chưa gồm thuế nhập khẩu, thuế nội địa và phí hải quan tại nước nhận. Người nhận trả các khoản này.',
    // Biến của tin `order_updated`.
    'order_updated' => [
        'changes' => [
            'shipping_fee' => 'Phí giao hàng đã được điều chỉnh.',
            'lines_added' => 'Đã thêm hàng vào đơn.',
            'line_replaced' => 'Đã đổi một món sang mẫu khác.',
            'lines_cancelled' => 'Đã bớt hàng khỏi đơn.',
            'line_variant_changed' => 'Đã đổi size/màu của một món.',
        ],
        'total_increased' => 'Tổng tiền tăng :amount so với trước.',
        'total_decreased' => 'Tổng tiền giảm :amount so với trước.',
        'due_on_delivery' => 'Số tiền cần trả khi nhận hàng: :amount',
        'refund' => 'Nếu bạn đã trả thừa, cửa hàng sẽ hoàn lại phần chênh lệch.',
    ],
    // Biến `payment_note` của tin `staff_order_placed`.
    'staff_order_placed' => [
        'due_on_delivery' => 'Thu khi giao hàng: :amount',
        'paid' => 'Đã thanh toán.',
        'awaiting_payment' => 'Chưa thanh toán, đang chờ khách trả tiền.',
    ],
];
