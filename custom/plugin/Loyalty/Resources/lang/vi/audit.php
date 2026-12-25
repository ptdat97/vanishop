<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'loyalty.tier.changed' => 'Đổi hạng thành viên',
        'loyalty.tiers.updated' => 'Sửa các hạng thành viên',
    ],
    'subjects' => [
        'loyalty_tier' => 'Hạng thành viên',
    ],
    'fields' => [
        'spend_12m' => 'Chi tiêu 12 tháng',
        'downgrade' => 'Xuống hạng',
        'tiers' => 'Các hạng',
        'threshold_amount' => 'Mức chi tiêu',
    ],
];
