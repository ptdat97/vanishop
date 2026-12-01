<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'vn_pay_gateway' => [
        'code' => ' (mã ',
        'field_field_missing_from_vnpay' => 'Thiếu trường :field trong IPN VNPay.',
        'refund_manually' => ' — hoàn tiền thủ công.',
        'vnpay_atm_cards_international_cards' => 'VNPay (thẻ ATM, thẻ quốc tế, QR)',
        'vnpay_declined_refund' => 'VNPay từ chối hoàn tiền',
        'vnpay_has_not_confirmed_original' => 'VNPay chưa xác nhận giao dịch thanh toán gốc — hoàn tiền thủ công.',
        'vnpay_ipn_another_website_code' => 'IPN VNPay của mã website khác.',
        'vnpay_ipn_signature_does_not' => 'Chữ ký IPN VNPay không khớp.',
    ],
    'vn_pay_service_provider' => [
        'least_300_leave_empty_use' => 'Tối thiểu 300 giây. Mặc định: 900.',
        'leave_empty_use_vnpay_return_url' => 'Để trống để dùng Return URL chung của Core.',
        'leave_empty_use_vnpay_tmn' => 'Bắt buộc. Nhập mã website do VNPay cấp.',
        'custom_return_url' => 'Return URL tuỳ chỉnh',
        'payment_timeout_seconds' => 'Thời gian chờ thanh toán (giây)',
        'secret_key_vnp_hashsecret' => 'Khoá bí mật (vnp_HashSecret)',
        'stored_encrypted_leave_empty_use' => 'Được lưu mã hoá. Bắt buộc để xác minh callback VNPay.',
        'test_environment_sandbox' => 'Môi trường thử nghiệm (sandbox)',
        'turn_off_production_leave_empty' => 'Mặc định bật để thử nghiệm. Tắt sau khi nhập thông tin production.',
        'website_code_vnp_tmncode' => 'Mã website (vnp_TmnCode)',
    ],
];
