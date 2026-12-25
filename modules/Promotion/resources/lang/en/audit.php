<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'promotion.created' => 'Created promotion',
        'promotion.updated' => 'Updated promotion',
        'promotion.deleted' => 'Deleted promotion',
        'promotion.campaign.created' => 'Created campaign',
        'promotion.campaign.updated' => 'Updated campaign',
        'promotion.campaign.deleted' => 'Deleted campaign',
        'promotion.campaign_activated' => 'Activated campaign',
        'promotion.campaign_stopped' => 'Stopped campaign',
        'promotion.vouchers_created' => 'Created vouchers',
        'promotion.voucher_deleted' => 'Deleted voucher',
        'promotion.voucher_status' => 'Changed voucher status',
    ],
    'subjects' => [
        'promotion' => 'Promotion',
        'campaign' => 'Campaign',
        'voucher' => 'Voucher',
    ],
    'fields' => [
        'rules' => 'Rules',
        'rule_type' => 'Rule type',
        'config' => 'Configuration',
        'basis' => 'Basis',
        'min_subtotal' => 'Minimum subtotal',
        'max_amount' => 'Maximum discount',
        'basis_points' => 'Rate (basis points)',
        'owner' => 'Owning plugin',
        'conditions' => 'Conditions',
        'sample' => 'Sample',
        'customer_id' => 'Customer',
    ],
];
