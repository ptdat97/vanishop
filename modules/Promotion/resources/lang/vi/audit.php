<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'promotion.created' => 'Tạo khuyến mãi',
        'promotion.updated' => 'Sửa khuyến mãi',
        'promotion.deleted' => 'Xoá khuyến mãi',
        'promotion.campaign.created' => 'Tạo chiến dịch',
        'promotion.campaign.updated' => 'Sửa chiến dịch',
        'promotion.campaign.deleted' => 'Xoá chiến dịch',
        'promotion.campaign_activated' => 'Kích hoạt chiến dịch',
        'promotion.campaign_stopped' => 'Dừng chiến dịch',
        'promotion.vouchers_created' => 'Tạo mã giảm giá',
        'promotion.voucher_deleted' => 'Xoá mã giảm giá',
        'promotion.voucher_status' => 'Bật/tắt mã giảm giá',
    ],
    'subjects' => [
        'promotion' => 'Khuyến mãi',
        'campaign' => 'Chiến dịch',
        'voucher' => 'Mã giảm giá',
    ],
    'fields' => [
        'rules' => 'Quy tắc',
        'rule_type' => 'Loại quy tắc',
        'config' => 'Thiết lập',
        'basis' => 'Tính trên',
        'min_subtotal' => 'Tạm tính tối thiểu',
        'max_amount' => 'Giảm tối đa',
        'basis_points' => 'Mức giảm (phần vạn)',
        'owner' => 'Plugin sở hữu',
        'conditions' => 'Điều kiện',
        'sample' => 'Ví dụ',
        'customer_id' => 'Khách hàng',
    ],
];
