# vani.phone-otp-login

Thêm cách đăng nhập bằng mã OTP gửi tới số điện thoại, bên cạnh email + mật khẩu của Core. Mã đi qua kênh OTP đang bật (SMS brandname, Zalo ZNS, hoặc email trên hồ sơ). Hành vi tài khoản: [customer §3–4](../../../docs/03-domains/customer.md).

```bash
php artisan vani:plugin:install vani.phone-otp-login && php artisan vani:plugin:enable vani.phone-otp-login
```

- **Storefront**: khung nhập SĐT/OTP trên trang đăng nhập (slot `vani.storefront.account.login`), form gửi `POST …/otp` và `…/verify`; đăng nhập vào phiên qua `CustomerSignIn` của Core.
- **Storefront API**: `POST …/otp/request` (202), `POST …/otp/verify` — trả hồ sơ khách và token Bearer một lần trong `meta.token` ([ADR-024](../../../docs/19-adr/ADR-024-customer-api-token.md)).
- SĐT chưa có hồ sơ → tạo tài khoản (không email); hồ sơ khách vãng lai cùng SĐT → thành tài khoản, giữ lịch sử đơn. Dùng contract `Modules\Customer\Contracts\PhoneOtpLogin`.
- **Dữ liệu**: không có bảng riêng.
