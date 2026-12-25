<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'return.approved' => 'Approved return',
        'return.rejected' => 'Rejected return',
        'return.cancelled' => 'Cancelled return',
        'return.in_transit' => 'Return in transit',
        'return.received' => 'Received return',
        'return.resolved' => 'Resolved return',
        'return.exchanged' => 'Created exchange order',
        'return.reason_saved' => 'Saved return reason',
        'return.reason_deleted' => 'Deleted return reason',
    ],
    'subjects' => [
        'return_request' => 'Return request',
        'return_reason' => 'Return reason',
    ],
    'fields' => [
        'replacement' => 'Replacement order',
        'payable' => 'Customer pays',
        'refunded' => 'Refunded',
        'tracking' => 'Tracking code',
        'damaged' => 'Damaged',
        'return_shipping_fee' => 'Return shipping fee',
        'return_shipping_payer' => 'Return shipping payer',
    ],
];
