<?php

return [
    'product_views_service_provider' => [
        'views_30_days' => 'Lượt xem 30 ngày',
    ],
    'flush_views_command' => [
        'flushed' => 'Đã ghi :count lượt xem.',
        'compacted' => 'Đã gộp :count dòng theo giờ.',
    ],
    'operations' => [
        'flush' => ['label' => 'Ghi lượt xem sản phẩm', 'description' => 'Ghi lượt xem sản phẩm đang đếm trong cache xuống cơ sở dữ liệu.'],
        'compact' => ['label' => 'Gộp lượt xem cũ', 'description' => 'Gộp lượt xem theo giờ cũ hơn 30 ngày thành theo ngày.'],
    ],
];
