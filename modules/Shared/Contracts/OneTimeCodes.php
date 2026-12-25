<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use Modules\Shared\Contracts\Data\OtpAudience;
use Modules\Shared\Contracts\Data\OtpIssued;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\Data\OtpRequest;

/**
 * Mã một lần dùng chung cho khách và nhân viên: phát, giới hạn, kiểm. Chỉ trả lời "người này giữ mã đã gửi"; tài khoản nào, được
 * vào hay không, phiên nào là việc của module gọi.
 */
interface OneTimeCodes
{
    /** Có kênh nào gửi được tới liên hệ này không. */
    public function canReach(OtpRecipient $recipient): bool;

    /** Đang có kênh nào tới được số điện thoại không — để ẩn lựa chọn dùng mã khi cửa hàng chưa nối kênh. */
    public function reachesPhones(): bool;

    /**
     * Gửi mã mới; mã cũ cùng nhóm, việc và `subject` hết dùng được.
     *
     * @throws OtpRejected
     */
    public function issue(OtpRequest $request): OtpIssued;

    /**
     * Dùng mã mới nhất của `subject` (một lần).
     *
     * @throws OtpRejected
     */
    public function verify(OtpAudience $audience, OtpPurpose $purpose, string $subject, string $code): void;

    /**
     * Dùng mã của đúng một lần xác thực (một lần).
     *
     * @return string `subject` đã được chứng minh
     *
     * @throws OtpRejected
     */
    public function verifyChallenge(OtpAudience $audience, OtpPurpose $purpose, string $challengeId, string $code): string;
}
