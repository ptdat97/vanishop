<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'viet_qr_gateway' => [
        'required_data_missing_from_vietqr' => 'Required data is missing from the VietQR callback.',
        'vietqr_callback_signature_does_not' => 'VietQR callback signature does not match.',
        'vietqr_scan_transfer' => 'VietQR (scan to transfer)',
    ],
    'viet_qr_service_provider' => [
        'account_holder' => 'Account holder',
        'account_number' => 'Account number',
        'bank_id' => 'VietQR bank ID',
        'callback_secret' => 'Callback HMAC secret',
        'leave_empty_use_default' => 'The built-in default is used until you set a value here.',
        'payment_timeout_seconds' => 'Payment timeout (seconds)',
        'qr_template' => 'QR template',
        'secret_help' => 'Stored encrypted. Required to verify callbacks; configure this value before enabling VietQR.',
    ],
];
