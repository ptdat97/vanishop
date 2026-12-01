<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'bank_transfer_service_provider' => [
        'account_holder' => 'Account holder',
        'account_number' => 'Account number',
        'bank' => 'Bank',
        'leave_empty_use_default' => 'Default: 24 hours.',
        'missing_account_number_method_hidden' => 'Missing account number → the method is hidden at checkout.',
        'payment_timeout_seconds' => 'Payment timeout (seconds)',
    ],
    'manual_bank_transfer_gateway' => [
        'manual_bank_transfer_has_no' => 'Manual bank transfer has no callback.',
        'manual_bank_transfer_refund' => 'Manual bank transfer refund.',
    ],
];
