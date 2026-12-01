<?php

/*
 * Cấu hình mặc định của plugin vani.vnpay. Admin → Cài đặt (namespace vani.vnpay) ghi đè các giá trị này.
 */

return [
    // Mã website (vnp_TmnCode) và khoá bí mật (vnp_HashSecret) VNPay cấp.
    'tmn_code' => '',
    'hash_secret' => '',

    // true: môi trường thử nghiệm sandbox.vnpayment.vn.
    'sandbox' => true,

    // Thời gian khách được thanh toán (giây) — vnp_ExpireDate.
    'ttl' => 900,

    // URL khách quay về sau khi thanh toán (ghi đè cho storefront headless). Để trống: Return URL chung của Core (/_vani/payments/vnpay/return) → trang đơn hàng.
    // Storefront headless đặt URL của frontend (frontend gọi GET /api/storefront/v1/payments/{id} để biết kết quả).
    'return_url' => '',
];
