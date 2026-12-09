<?php

/*
| Hook công khai của module Inventory. Danh mục tổng: docs/04-extension/extension-point-catalog.md
*/

return [
    'vani.inventory.low_stock_threshold' => [
        'type' => 'filter',
        'visibility' => 'public',
        'since' => '0.5.182',
        'on_error' => 'skip',
        'args' => ['threshold' => 'int', 'productId' => 'int', 'categories' => 'list<array{id?: int, slug?: string}>'],
        'description' => 'Ngưỡng "sắp hết hàng" khách thấy cho một sản phẩm (trạng thái low_stock của Storefront API, nhãn của theme và plugin). Nhận ngưỡng chung của cửa hàng, trả int ≥ 0 (vd. ngưỡng riêng theo danh mục). Chỉ đọc; Admin vẫn dùng ngưỡng chung.',
    ],
];
