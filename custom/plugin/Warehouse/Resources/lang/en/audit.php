<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'inventory.transfer.created' => 'Created stock transfer',
        'inventory.transfer.shipped' => 'Shipped stock transfer',
        'inventory.transfer.received' => 'Received stock transfer',
        'inventory.transfer.cancelled' => 'Cancelled stock transfer',
    ],
    'subjects' => [
        'stock_transfer' => 'Stock transfer',
    ],
    'fields' => [
        'restocked' => 'Restocked',
    ],
];
