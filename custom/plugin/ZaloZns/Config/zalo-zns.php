<?php

/*
 * Giá trị mặc định cho vani.zalo-zns; cấu hình thực tế quản lý tại Admin → Plugin.
 */

return [
    'api_base' => 'https://business.openapi.zalo.me',
    'oauth_base' => 'https://oauth.zaloapp.com',

    // Ứng dụng Zalo liên kết với Official Account.
    'app_id' => '',
    'app_secret' => '',

    // Refresh token ban đầu (lấy khi cấp quyền OA). Zalo cấp refresh token MỚI mỗi lần làm mới; plugin lưu
    // bản mới nhất trong cache store (nên dùng store bền: database/redis).
    'refresh_token' => '',
    'cache_store' => 'default',

    // development = chỉ gửi tới SĐT quản trị/tester của OA, không tính phí.
    'mode' => 'production',

    // Mẫu ZNS OTP đã được Zalo duyệt; tham số chứa mã.
    'otp_template_id' => '',
    'otp_param' => 'otp',
];
