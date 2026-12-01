<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'vn_pay_gateway' => [
        'code' => ' (code',
        'field_field_missing_from_vnpay' => 'Field :field is missing from the VNPay IPN.',
        'refund_manually' => ' — refund manually.',
        'vnpay_atm_cards_international_cards' => 'VNPay (ATM cards, international cards, QR)',
        'vnpay_declined_refund' => 'VNPay declined the refund',
        'vnpay_has_not_confirmed_original' => 'VNPay has not confirmed the original payment — refund manually.',
        'vnpay_ipn_another_website_code' => 'VNPay IPN for another website code.',
        'vnpay_ipn_signature_does_not' => 'VNPay IPN signature does not match.',
    ],
    'vn_pay_service_provider' => [
        'least_300_leave_empty_use' => 'At least 300 seconds. Default: 900.',
        'leave_empty_use_vnpay_return_url' => 'Leave empty to use the Core return URL.',
        'leave_empty_use_vnpay_tmn' => 'Required. Enter the website code issued by VNPay.',
        'custom_return_url' => 'Custom return URL',
        'payment_timeout_seconds' => 'Payment timeout (seconds)',
        'secret_key_vnp_hashsecret' => 'Secret key (vnp_HashSecret)',
        'stored_encrypted_leave_empty_use' => 'Stored encrypted. Required to verify VNPay callbacks.',
        'test_environment_sandbox' => 'Test environment (sandbox)',
        'turn_off_production_leave_empty' => 'Enabled by default for testing. Turn off after configuring production credentials.',
        'website_code_vnp_tmncode' => 'Website code (vnp_TmnCode)',
    ],
];
