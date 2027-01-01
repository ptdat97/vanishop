<?php

// Chữ của màn Nhật ký thao tác (Identity `AuditTexts`): mã hành động, loại đối tượng, khoá trong nội dung thay đổi.
return [
    'actions' => [
        'payment.retried' => 'Switched payment method',
        'payment.switched_to_cod' => 'Switched to cash on delivery',
        'payment.confirmed_manually' => 'Confirmed payment manually',
        'payment.cod_collected_manually' => 'Recorded COD collection',
        'payment.reconciliation_resolved' => 'Resolved reconciliation entry',
        'payment.refund_account_saved' => 'Saved refund account',
        'payment.amount_due_changed' => 'Changed amount due',
        'payment.supplement_opened' => 'Opened supplementary payment',
        'payment.refund_created' => 'Created refund',
        'payment.refund_requested' => 'Requested refund',
        'payment.refund_approved' => 'Approved refund',
        'payment.refund_rejected' => 'Rejected refund',
        'payment.refund_superseded' => 'Replaced refund request with a full refund',
        'payment.refund_completed' => 'Completed refund',
        'payment.refund_gateway_failed' => 'Gateway refund failed',
    ],
    'subjects' => [
        'payment' => 'Payment',
        'refund' => 'Refund',
        'reconciliation_entry' => 'Reconciliation entry',
    ],
    'fields' => [
        'change' => 'Change',
        'resolution' => 'Resolution',
        'bank' => 'Bank',
        'gateway' => 'Payment gateway',
        'refund' => 'Refund',
    ],
];
