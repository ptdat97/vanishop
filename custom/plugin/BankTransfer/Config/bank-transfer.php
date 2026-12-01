<?php

/*
 * Cấu hình mặc định của vani.bank-transfer — Admin → Cài đặt (namespace vani.bank-transfer) ghi đè.
 * Thiếu số tài khoản → phương thức ẩn ở checkout.
 */

return [
    'account' => [
        'bank' => '',
        'account_number' => '',
        'account_name' => '',
    ],

    // Thời gian chờ khách chuyển khoản (giây) trước khi thanh toán hết hạn.
    'ttl' => 86_400,
];
