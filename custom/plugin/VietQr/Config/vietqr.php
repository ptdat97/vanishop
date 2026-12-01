<?php

/*
 * Giá trị mặc định cho vani.vietqr; cấu hình thực tế quản lý tại Admin → Plugin.
 * Tài khoản nhận tiền của cửa hàng.
 */

return [
    'account' => [
        'bank_id' => '970436',
        'account_no' => '',
        'account_name' => '',
        'template' => 'compact2',
    ],

    // Khoá HMAC dùng xác minh webhook/IPN. Bắt buộc cấu hình trong Admin ở môi trường thật.
    'secret' => '',

    // Thời gian khách được quét QR (giây).
    'ttl' => 900,
];
