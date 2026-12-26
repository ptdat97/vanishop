<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'storefront.theme_settings_updated' => 'Updated theme settings',
        'storefront.maintenance_preview' => 'Granted maintenance preview',
        'storefront.policies_published' => 'Published policies',
        'storefront.menu_published' => 'Published menu',
        'storefront.menu_restored' => 'Restored menu',
        'storefront.page_cache_cleared' => 'Cleared page cache',
        'storefront.builder_updated' => 'Updated home page',
        'storefront.builder_reset' => 'Reset home page',
    ],
    'subjects' => [
        'storefront' => 'Storefront',
        'storefront_menu' => 'Menu',
    ],
    'fields' => [
        'version' => 'Version',
        'important' => 'Important change',
        'hours' => 'Hours',
    ],
];
