<?php

// Chuỗi giao diện Vue của Admin (ADR-049): t('vani-back-in-stock::admin.<trang>.<khoá>').

return [
    'index' => [
        'all_brands' => 'Mọi thương hiệu',
        'all_categories' => 'Mọi danh mục',
        'available' => 'Tồn bán được',
        'brand' => 'Thương hiệu',
        'category' => 'Danh mục',
        'converted' => 'Đã mua sau khi báo',
        'empty' => 'Chưa có khách nào chờ hàng.',
        'export' => 'Xuất CSV',
        'notified' => 'Đã báo (30 ngày)',
        'oldest' => 'Chờ lâu nhất từ',
        'product' => 'Sản phẩm',
        'search' => 'Tìm theo tên, mã sản phẩm, SKU…',
        'subtitle' => 'SKU nhiều khách chờ nên nhập trước. Khách tự đăng ký ở trang sản phẩm khi size/màu hết hàng.',
        'title' => 'Khách chờ hàng',
        'untracked' => 'Không theo dõi',
        'waiting' => 'Khách chờ',
    ],
    'show' => [
        'cancel' => 'Huỷ',
        'cancel_confirm' => 'Huỷ đăng ký này? Khách sẽ không nhận tin khi có hàng.',
        'closed_at' => 'Đóng lúc',
        'contact' => 'Liên hệ',
        'contact_removed' => 'Đã xoá',
        'converted' => 'Đã mua',
        'created_at' => 'Đăng ký lúc',
        'empty' => 'SKU này chưa có đăng ký nào.',
        'notify' => 'Báo ngay lô kế tiếp',
        'notify_confirm' => 'Gửi tin cho lô khách chờ sớm nhất ngay bây giờ?',
        'status' => 'Trạng thái',
        'waiting' => ':count khách đang chờ',
    ],
    'status' => [
        'cancelled' => 'Đã huỷ',
        'discontinued' => 'Ngừng bán',
        'expired' => 'Hết hạn',
        'notified' => 'Đã báo',
        'waiting' => 'Đang chờ',
    ],
];
