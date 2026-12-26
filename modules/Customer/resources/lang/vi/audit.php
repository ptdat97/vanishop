<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'customer.merged' => 'Gộp hồ sơ khách',
        'customer.anonymized' => 'Ẩn danh khách',
        'customer.data_exported' => 'Xuất dữ liệu cá nhân của khách',
        'customer.segment_changed' => 'Đổi nhóm và nhãn khách',
        'customer.group_changed' => 'Đổi nhóm khách',
        'customer.tagged' => 'Gắn nhãn khách',
        'customer.untagged' => 'Bỏ nhãn khách',
        'customer.group.created' => 'Tạo nhóm khách',
        'customer.group.updated' => 'Sửa nhóm khách',
        'customer.group.deleted' => 'Xoá nhóm khách',
    ],
    'subjects' => [
        'customer' => 'Khách hàng',
        'customer_group' => 'Nhóm khách',
    ],
    'fields' => [
        'orders' => 'Số đơn',
        'group' => 'Nhóm',
        'tag' => 'Nhãn',
        'tags' => 'Nhãn',
    ],
];
