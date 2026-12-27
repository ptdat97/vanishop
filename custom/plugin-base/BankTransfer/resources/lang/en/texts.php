<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'bank_transfer_service_provider' => [
        'account_holder' => 'Account holder',
        'account_number' => 'Account number',
        'bank' => 'Bank',
        'bank_code_help' => 'Choose the bank to show customers a QR code with the amount and order number filled in. Leave empty and customers type them in.',
        'leave_empty_use_default' => 'Default: 24 hours.',
        'missing_account_number_method_hidden' => 'Missing account number → the method is hidden at checkout.',
        'other_bank' => 'Other bank name',
        'other_bank_help' => 'Only used when the bank is not in the list above (no QR code).',
        'payment_timeout_seconds' => 'Payment timeout (seconds)',
    ],
];
