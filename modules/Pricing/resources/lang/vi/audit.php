<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'pricing.price_list.created' => 'Tạo bảng giá',
        'pricing.price_list.updated' => 'Sửa bảng giá',
        'pricing.price_list.deleted' => 'Xoá bảng giá',
        'pricing.price_list.deactivated' => 'Tắt bảng giá',
        'pricing.price_list.scheduled' => 'Đổi lịch bảng giá',
        'pricing.prices.updated' => 'Sửa giá trong bảng giá',
    ],
    'subjects' => [
        'price_list' => 'Bảng giá',
    ],
    'fields' => [
        'managed_by' => 'Do plugin quản lý',
        'variants' => 'Số biến thể',
    ],
];
