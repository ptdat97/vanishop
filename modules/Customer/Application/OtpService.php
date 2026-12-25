<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Modules\Customer\Contracts\CustomerRejected;
use Modules\Shared\Contracts\Data\OtpAudience;
use Modules\Shared\Contracts\Data\OtpIssued;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\Data\OtpRequest;
use Modules\Shared\Contracts\OneTimeCodes;
use Modules\Shared\Contracts\OtpRejected;

/**
 * Mã một lần của khách: luật ai nhận mã ở đâu và lỗi `customer.otp_*`. Phát, giới hạn và kiểm mã ở khung chung `OneTimeCodes`.
 */
final class OtpService
{
    public function __construct(private readonly OneTimeCodes $codes) {}

    /**
     * Mã gửi riêng tới SĐT: chỉ kênh tới được SĐT (do plugin thêm) — mã qua email không chứng minh khách giữ SĐT.
     */
    public function requestToPhone(string $e164, OtpPurpose $purpose, string $ip): OtpIssued
    {
        return $this->issue($e164, new OtpRecipient($e164), $purpose, $ip);
    }

    /** Có kênh gửi mã tới SĐT không (plugin thêm kênh đang bật). */
    public function canReachPhone(string $e164): bool
    {
        return $this->codes->canReach(new OtpRecipient($e164));
    }

    public function reachesPhones(): bool
    {
        return $this->codes->reachesPhones();
    }

    /**
     * Mã cho khách đã đăng nhập (xác nhận thao tác nhạy cảm — xoá tài khoản, L40): liên hệ lấy từ hồ sơ; khoá mã là SĐT, khách
     * chỉ có email dùng `c:<id>` (cùng giới hạn tần suất và số lần thử).
     */
    public function requestForCustomer(int $customerId, ?string $phone, ?string $email, ?string $fullName, OtpPurpose $purpose, string $ip): OtpIssued
    {
        return $this->issue(self::customerKey($customerId, $phone), new OtpRecipient((string) $phone, $email, $fullName), $purpose, $ip);
    }

    public function verifyForCustomer(int $customerId, ?string $phone, OtpPurpose $purpose, string $code): void
    {
        $this->verify(self::customerKey($customerId, $phone), $purpose, $code);
    }

    /**
     * @throws CustomerRejected otp_invalid
     */
    public function verify(string $e164, OtpPurpose $purpose, string $code): void
    {
        $this->translated(fn () => $this->codes->verify(OtpAudience::Customer, $purpose, $e164, $code));
    }

    /**
     * @return string SĐT đã được chứng minh
     *
     * @throws CustomerRejected otp_invalid
     */
    public function verifyChallenge(OtpPurpose $purpose, string $challengeId, string $code): string
    {
        return $this->translated(fn (): string => $this->codes->verifyChallenge(OtpAudience::Customer, $purpose, $challengeId, $code));
    }

    private static function customerKey(int $customerId, ?string $phone): string
    {
        return $phone !== null && $phone !== '' ? $phone : "c:{$customerId}";
    }

    private function issue(string $subject, OtpRecipient $recipient, OtpPurpose $purpose, string $ip): OtpIssued
    {
        return $this->translated(fn (): OtpIssued => $this->codes->issue(new OtpRequest(OtpAudience::Customer, $purpose, $subject, $recipient, $ip)));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function translated(callable $call): mixed
    {
        try {
            return $call();
        } catch (OtpRejected $rejected) {
            throw match ($rejected->errorCode()) {
                OtpRejected::RATE_LIMITED => CustomerRejected::otpRateLimited($rejected->retryAfter),
                OtpRejected::UNAVAILABLE => CustomerRejected::otpUnavailable(),
                default => CustomerRejected::otpInvalid(),
            };
        }
    }
}
