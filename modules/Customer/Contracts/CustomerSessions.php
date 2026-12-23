<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts;

use Modules\Customer\Contracts\Data\CustomerData;

/**
 * Service contract: đăng nhập khách cho bề mặt khác ngoài Storefront API (native storefront lưu token trong phiên).
 * Cùng quy tắc với API (ADR-024): email + mật khẩu (mặc định, 0.5.12), token mờ, chỉ lưu băm. OTP theo SĐT là plugin
 * (`PhoneOtpLogin`).
 *
 * Lỗi nghiệp vụ ném CustomerRejected.
 */
interface CustomerSessions
{
    /** Khách đã nhận diện của request (middleware `vani.customer` / `vani.customer-session`): `$request->attributes->get(...)` → model khách (đọc `id`; cần dữ liệu khách thì `Customers::find($id)` → `CustomerData`), null = chưa đăng nhập. */
    public const string REQUEST_ATTRIBUTE = 'customer';

    /** Cookie "Ghi nhớ đăng nhập" của storefront native (mã hoá, HttpOnly): giữ token khách để mở lại phiên web đã hết hạn. */
    public const string REMEMBER_COOKIE = 'vani_remember';

    public const int REMEMBER_DAYS = 30;

    /** Lý do phải xác minh khi đăng ký (0.5.197): cài đặt cửa hàng yêu cầu. */
    public const string REGISTRATION_REASON_SETTING = 'setting';

    /** Lý do phải xác minh khi đăng ký (0.5.197): email/SĐT đã thuộc hồ sơ khách đặt hàng không đăng nhập — xác minh để nhận lịch sử đơn. */
    public const string REGISTRATION_REASON_EXISTING_CUSTOMER = 'existing_customer';

    /**
     * Đăng ký (0.5.114): họ tên, email, SĐT, mật khẩu. Cài đặt cửa hàng `customer.registration_verification` quyết định:
     * `registered` (tạo ngay, kèm `session`), `verify_email` (đã gửi link, gọi `verifyRegistration`), `verify_otp` (đã gửi mã tới
     * SĐT, gọi `verifyRegistrationOtp`). Email/SĐT trùng hồ sơ khách vãng lai đã đặt hàng luôn phải xác minh trước khi nhận lịch sử
     * đơn. `$marketingEmail` = khách tích "Nhận ưu đãi qua email"; đồng ý chỉ ghi khi tài khoản được tạo. `reason` (0.5.197) khi phải
     * xác minh: `existing_customer` (email/SĐT trùng hồ sơ khách đã có — kể cả khi cài đặt là "không xác minh") hoặc `setting`;
     * `registered` → null.
     *
     * @return array{status: 'registered'|'verify_email'|'verify_otp', reason: 'setting'|'existing_customer'|null, email: string, phone: string, expires_in: int|null, channel: string|null, session: array{customer: CustomerData, token: string}|null}
     */
    public function register(string $email, string $password, string $fullName, string $phone, bool $marketingEmail = false, string $ip = '', ?string $device = null): array;

    /**
     * Bấm link xác minh → tạo tài khoản (hoặc nhận hồ sơ khách vãng lai cùng email) và đăng nhập.
     *
     * @return array{customer: CustomerData, token: string}
     */
    public function verifyRegistration(string $token, ?string $device = null): array;

    /**
     * Mã OTP đăng ký gửi tới SĐT (0.5.114) → tạo tài khoản (hoặc nhận hồ sơ khách vãng lai cùng SĐT) và đăng nhập.
     *
     * @return array{customer: CustomerData, token: string}
     */
    public function verifyRegistrationOtp(string $phone, string $code, ?string $device = null): array;

    /**
     * @return array{customer: CustomerData, token: string}
     */
    public function loginWithPassword(string $email, string $password, string $ip, ?string $device = null): array;

    /** Gửi link đặt lại mật khẩu nếu email là tài khoản; không báo email có tồn tại hay không. */
    public function requestPasswordReset(string $email): void;

    /** Đặt mật khẩu mới bằng email + token trong link; sai/hết hạn → `CustomerRejected` `customer.password_reset_invalid`. */
    public function resetPassword(string $email, string $token, string $password): void;

    public function authenticate(string $token): ?CustomerData;

    public function logout(string $token): void;

    /**
     * Gửi link xác minh email hiện tại của tài khoản (0.5.32 — đổi/thêm email trong hồ sơ, hoặc khách bấm "Gửi lại").
     * Không có email hoặc đã xác minh → false (không gửi). Gửi quá nhiều tới một địa chỉ → `customer.too_many_attempts`.
     */
    public function sendEmailVerification(int $customerId): bool;

    /**
     * Bấm link xác minh email (email + token trong link): đánh dấu đã xác minh nếu email của tài khoản vẫn là email đã gửi
     * link. Link một lần, 24 giờ; sai/hết hạn/email đã đổi tiếp → null.
     */
    public function verifyEmail(string $email, string $token): ?CustomerData;

    /**
     * @return list<array<string, mixed>>
     */
    public function addresses(int $customerId): array;
}
