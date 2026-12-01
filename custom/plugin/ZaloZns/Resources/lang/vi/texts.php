<?php

// Chuỗi server-side cho cấu hình plugin và kiểm tra sức khoẻ.

return [
    'zalo_zns_service_provider' => [
        'advanced_endpoint' => 'Cấu hình nâng cao. Chỉ chấp nhận endpoint HTTPS chính thức của Zalo.',
        'api_base' => 'URL gốc API ZNS',
        'app_id' => 'Zalo App ID',
        'app_id_help' => 'Nhập App ID đã liên kết với Official Account.',
        'app_secret' => 'Zalo App Secret',
        'app_secret_help' => 'Được lưu mã hoá. Bắt buộc để xác thực với Zalo.',
        'application_default_cache_store' => 'Cache mặc định của ứng dụng',
        'cache_store_help' => 'Nên chọn store bền như database hoặc Redis. Mặc định dùng cache mặc định của ứng dụng.',
        'development' => 'Thử nghiệm (chỉ OA tester)',
        'mode' => 'Chế độ gửi',
        'mode_help' => 'Chế độ thử nghiệm chỉ gửi cho OA tester. Mặc định là Production.',
        'oauth_base' => 'URL gốc OAuth',
        'otp_param' => 'Tên tham số OTP trong template',
        'otp_template_id' => 'ID template OTP đã duyệt',
        'production' => 'Production',
        'refresh_token' => 'Refresh token ban đầu',
        'refresh_token_help' => 'Được lưu mã hoá. Zalo xoay token này; token mới nhất được lưu trong cache. Hãy cấu hình token ban đầu tại đây.',
        'token_cache_store' => 'Cache store của token',
    ],
    'zalo_zns_health_check' => [
        'app_credentials_missing' => 'Thiếu Zalo App ID hoặc App Secret. Cấu hình trong Admin → Plugin → vani.zalo-zns.',
        'development_mode' => 'ZNS đang ở chế độ thử nghiệm; tin chỉ gửi đến OA tester.',
        'refresh_token_missing' => 'Thiếu refresh token ban đầu của Zalo. Cấp quyền OA và cấu hình trong Admin → Plugin → vani.zalo-zns.',
    ],
];
