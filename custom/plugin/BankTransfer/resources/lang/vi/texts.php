<?php

// Chuỗi hiển thị từ server (ADR-049): nhãn định nghĩa, thông báo, lỗi — đọc bằng __('<namespace>::texts.<mục>.<khoá>').

return [
    'bank_transfer_service_provider' => [
        'account_holder' => 'Chủ tài khoản',
        'account_number' => 'Số tài khoản',
        'bank' => 'Ngân hàng',
        'bank_code_help' => 'Chọn ngân hàng để trang đơn của khách có mã QR điền sẵn số tiền và mã đơn. Để trống thì khách tự nhập.',
        'leave_empty_use_default' => 'Mặc định: 24 giờ.',
        'missing_account_number_method_hidden' => 'Thiếu số tài khoản → phương thức ẩn ở checkout.',
        'other_bank' => 'Tên ngân hàng khác',
        'other_bank_help' => 'Chỉ dùng khi ngân hàng không có trong danh sách trên (không có mã QR).',
        'payment_timeout_seconds' => 'Thời hạn thanh toán (giây)',
    ],
];
