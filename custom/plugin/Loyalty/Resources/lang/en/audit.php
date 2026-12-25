<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'loyalty.tier.changed' => 'Changed loyalty tier',
        'loyalty.tiers.updated' => 'Updated loyalty tiers',
    ],
    'subjects' => [
        'loyalty_tier' => 'Loyalty tier',
    ],
    'fields' => [
        'spend_12m' => '12-month spend',
        'downgrade' => 'Downgrade',
        'tiers' => 'Tiers',
        'threshold_amount' => 'Spend threshold',
    ],
];
