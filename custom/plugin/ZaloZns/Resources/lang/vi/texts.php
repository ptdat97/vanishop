<?php

// Chuỗi server-side của plugin Zalo.

return [
    'connect_failed' => 'Chưa kết nối được với Zalo. Kiểm tra App ID, khoá bí mật và địa chỉ callback đã khai ở Zalo rồi thử lại.',
    'connected' => 'Đã kết nối Zalo. Mẫu tin đang được đồng bộ.',
    'disconnected' => 'Đã ngắt kết nối Zalo.',
    'health' => [
        'credentials_missing' => 'Thiếu App ID hoặc khoá bí mật của ứng dụng Zalo. Nhập ở cấu hình plugin.',
        'development_mode' => 'Đang ở chế độ thử: tin chỉ tới quản trị viên của ứng dụng hoặc OA.',
        'last_error' => 'Zalo báo lỗi: :error. Kiểm tra OA hoặc kết nối lại ở Hệ thống → Zalo.',
        'not_connected' => 'Chưa kết nối Official Account hoặc quyền đã hết hạn. Kết nối ở Hệ thống → Zalo.',
        'otp_template' => 'Đã bật gửi mã xác thực nhưng mẫu tin mã xác thực chưa được Zalo duyệt hoặc chưa đồng bộ.',
        'webhook_secret_missing' => 'Chưa nhập khoá bí mật webhook nên không biết tin đã tới máy khách hay chưa.',
    ],
    'menu' => 'Zalo',
    'operations' => [
        'sync' => [
            'description' => 'Lấy mẫu tin đã duyệt và hạn mức gửi từ Zalo, đồng thời giữ kết nối còn hiệu lực.',
            'label' => 'Đồng bộ Zalo',
        ],
    ],
    'permission_manage' => 'Kết nối Zalo và xem tin đã gửi qua Zalo',
    'settings' => [
        'app_id' => 'App ID',
        'app_id_help' => 'ID ứng dụng ở Zalo for Developers, đã liên kết với Official Account.',
        'app_secret' => 'Khoá bí mật của ứng dụng',
        'app_secret_help' => 'Lưu mã hoá. Lưu xong thì vào Hệ thống → Zalo để kết nối.',
        'development' => 'Thử nghiệm (chỉ gửi tới quản trị viên)',
        'mode' => 'Chế độ gửi',
        'mode_help' => 'Chế độ thử nghiệm chỉ gửi tới quản trị viên của ứng dụng hoặc OA.',
        'otp_enabled' => 'Gửi mã xác thực cho khách qua Zalo',
        'otp_enabled_help' => 'Dùng cho xác minh đăng ký và xoá tài khoản. Tắt mục này không ảnh hưởng tin đơn hàng.',
        'otp_template_id' => 'ID mẫu tin mã xác thực',
        'otp_template_id_help' => 'Mẫu loại OTP đã được Zalo duyệt. Mẫu cần ghi thời hạn của mã và nhắc không chia sẻ mã.',
        'production' => 'Gửi thật',
        'webhook_secret' => 'Khoá bí mật webhook của OA',
        'webhook_secret_help' => 'Lưu mã hoá. Lấy ở mục Webhook của ứng dụng Zalo, dùng để kiểm chữ ký.',
    ],
    'syncing' => 'Đang đồng bộ với Zalo, tải lại trang sau ít phút.',
];
