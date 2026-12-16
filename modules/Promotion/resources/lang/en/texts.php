<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'discount_types' => [
        'amount_off_product' => 'Amount off products',
        'amount_off_order' => 'Amount off order',
        'percent_off_product' => 'Percentage off products',
        'percent_off_order' => 'Percentage off order',
    ],
    'amount_off_action' => [
        'decrease_amount' => 'Decrease by amount',
        'discount_amount_must_greater_than' => 'The discount amount must be greater than 0.',
    ],
    'campaign_service' => [
        'price_list' => 'price list',
    ],
    'percent_off_action' => [
        'discount_percentage_must_between_0' => 'The discount percentage must be between 0.01% and 100%.',
        'max_amount_positive' => 'The maximum discount must be an amount greater than 0.',
    ],
    'promotion_service' => [
        'code_already_exists' => 'The code already exists.',
        'unsupported_discount_type' => 'Unsupported discount type.',
    ],
    'promotion_service_provider' => [
        'create_edit_promotions_vouchers' => 'Create/edit promotions and vouchers',
        'promotion' => 'Promotion',
        'view_promotions' => 'View promotions',
    ],
    'tabs' => [
        'promotion_promotions' => 'Promotions',
        'promotion_campaigns' => 'Campaigns',
    ],
];
