<?php

// Khai báo của plugin cho test kiến trúc của Core. Đường dẫn tính từ thư mục plugin.
return [
    // Trang storefront → Storefront API cho cùng dữ liệu (R37).
    'api_read_pairs' => [
        'storefront.p.vani-cms.blog' => ['api.storefront.x.vani-cms.posts.index', 'api.storefront.x.vani-cms.categories.index'],
        'storefront.p.vani-cms.post' => ['api.storefront.x.vani-cms.posts.show'],
        'storefront.p.vani-cms.page' => ['api.storefront.x.vani-cms.pages.show'],
    ],
    // Slot storefront → nơi client HTTP lấy cùng dữ liệu (tests/Architecture/StorefrontApiSourcesTest của Core).
    'storefront_slots' => [
        'vani.storefront.header.nav' => ['GET /store#/data/extensions/vani.cms/header_links'],
        'vani.storefront.footer.columns' => ['GET /store#/data/extensions/vani.cms/footer_links'],
    ],
];
