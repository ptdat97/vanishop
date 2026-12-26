<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'storefront.theme_settings_updated' => 'Sửa cài đặt giao diện',
        'storefront.maintenance_preview' => 'Cấp quyền xem trước khi bảo trì',
        'storefront.policies_published' => 'Công bố chính sách',
        'storefront.menu_published' => 'Xuất bản menu',
        'storefront.menu_restored' => 'Khôi phục menu',
        'storefront.page_cache_cleared' => 'Xoá cache trang',
        'storefront.builder_updated' => 'Sửa trang chủ',
        'storefront.builder_reset' => 'Trả trang chủ về mặc định',
    ],
    'subjects' => [
        'storefront' => 'Giao diện cửa hàng',
        'storefront_menu' => 'Menu',
    ],
    'fields' => [
        'version' => 'Phiên bản',
        'important' => 'Thay đổi quan trọng',
        'hours' => 'Số giờ',
    ],
];
