<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'inventory.stock.adjusted' => 'Adjusted stock',
        'inventory.stock.counted' => 'Set stock to counted quantity',
        'inventory.stock.safety_stock' => 'Set safety stock',
        'inventory.stock.bulk' => 'Bulk changed stock',
        'inventory.count.started' => 'Started stock count',
        'inventory.count.applied' => 'Applied stock count',
        'inventory.count.cancelled' => 'Cancelled stock count',
        'inventory.receipt.saved' => 'Saved stock receipt',
        'inventory.receipt.received' => 'Received stock receipt',
        'inventory.receipt.cancelled' => 'Cancelled stock receipt',
        'inventory.location.created' => 'Created location',
        'inventory.location.updated' => 'Updated location',
        'inventory.hold.released' => 'Released held stock',
        'inventory.hold.committed' => 'Committed held stock',
    ],
    'subjects' => [
        'stock_level' => 'Stock level',
        'stock_count' => 'Stock count',
        'stock_receipt' => 'Stock receipt',
        'location' => 'Location',
        'inventory_reconciliation' => 'Stock reconciliation',
    ],
    'fields' => [
        'cause' => 'Reason type',
        'location' => 'Location',
        'location_id' => 'Location',
        'delta' => 'Change',
        'safety_stock' => 'Safety stock',
        'units' => 'Units',
        'reservation_key' => 'Reservation key',
    ],
];
