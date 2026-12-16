<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'discount_types' => [
        'amount_off_product' => 'Giảm số tiền trên mỗi sản phẩm',
        'amount_off_order' => 'Giảm số tiền trên đơn',
        'percent_off_product' => 'Giảm % trên sản phẩm',
        'percent_off_order' => 'Giảm % trên đơn',
    ],
    'amount_off_action' => [
        'decrease_amount' => 'Giảm số tiền',
        'discount_amount_must_greater_than' => 'Số tiền giảm phải lớn hơn 0.',
    ],
    'campaign_service' => [
        'price_list' => 'bảng giá',
    ],
    'percent_off_action' => [
        'discount_percentage_must_between_0' => 'Phần trăm giảm phải từ 0,01% đến 100%.',
        'max_amount_positive' => 'Mức giảm tối đa phải là số tiền lớn hơn 0.',
    ],
    'promotion_service' => [
        'code_already_exists' => 'Mã đã tồn tại.',
        'unsupported_discount_type' => 'Loại giảm giá không hỗ trợ.',
    ],
    'promotion_service_provider' => [
        'create_edit_promotions_vouchers' => 'Tạo/sửa khuyến mãi và voucher',
        'promotion' => 'Khuyến mãi',
        'view_promotions' => 'Xem khuyến mãi',
    ],
    'tabs' => [
        'promotion_promotions' => 'Khuyến mãi',
        'promotion_campaigns' => 'Chiến dịch',
    ],
];
