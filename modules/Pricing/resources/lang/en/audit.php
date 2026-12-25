<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'pricing.price_list.created' => 'Created price list',
        'pricing.price_list.updated' => 'Updated price list',
        'pricing.price_list.deleted' => 'Deleted price list',
        'pricing.price_list.deactivated' => 'Deactivated price list',
        'pricing.price_list.scheduled' => 'Rescheduled price list',
        'pricing.prices.updated' => 'Updated prices',
    ],
    'subjects' => [
        'price_list' => 'Price list',
    ],
    'fields' => [
        'managed_by' => 'Managed by plugin',
        'variants' => 'Variants',
    ],
];
