<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'viet_qr_gateway' => [
        'required_data_missing_from_vietqr' => 'Thiếu dữ liệu bắt buộc trong callback VietQR.',
        'vietqr_callback_signature_does_not' => 'Chữ ký callback VietQR không khớp.',
        'vietqr_scan_transfer' => 'VietQR (Quét mã chuyển khoản)',
    ],
    'viet_qr_service_provider' => [
        'account_holder' => 'Chủ tài khoản',
        'account_number' => 'Số tài khoản',
        'bank_id' => 'Mã ngân hàng VietQR',
        'callback_secret' => 'Khoá HMAC callback',
        'leave_empty_use_default' => 'Dùng giá trị mặc định có sẵn cho đến khi bạn cấu hình tại đây.',
        'payment_timeout_seconds' => 'Thời hạn thanh toán (giây)',
        'qr_template' => 'Mẫu QR',
        'secret_help' => 'Được lưu mã hoá. Bắt buộc để xác minh callback; hãy cấu hình giá trị trước khi bật VietQR.',
    ],
];
