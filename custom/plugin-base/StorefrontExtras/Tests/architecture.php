<?php

// Khai báo của plugin cho test kiến trúc của Core. Đường dẫn tính từ thư mục plugin.
return [
    // Slot storefront → nơi client HTTP lấy cùng dữ liệu (tests/Architecture/StorefrontApiSourcesTest của Core).
    'storefront_slots' => [
        'vani.storefront.plp.card_badges' => ['GET /products#/data/*/extensions/vani.storefront-extras/bestseller'],
        'vani.storefront.pdp.badges' => ['GET /products/{slug}#/data/extensions/vani.storefront-extras/bestseller'],
        'vani.storefront.layout.body_end' => 'presentation: chỉ nạp script',
    ],
    // Cài đặt không công bố cho client: nơi client thấy kết quả của nó, hoặc lý do không cần.
    'private_settings' => [
        'bestseller_badge_count' => 'GET /products/{slug}#/data/extensions/vani.storefront-extras/bestseller',
    ],
];
