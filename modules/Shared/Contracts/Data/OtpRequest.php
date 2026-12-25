<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts\Data;

final readonly class OtpRequest
{
    public function __construct(
        public OtpAudience $audience,
        public OtpPurpose $purpose,
        /** Thứ được chứng minh: số E.164, hoặc khoá tài khoản khi mã gửi tới liên hệ khác. Giới hạn tần suất tính theo khoá này. */
        public string $subject,
        public OtpRecipient $recipient,
        public string $ip,
        /** ULID của lần xác thực khi nơi gọi phải trả nó trước lúc gửi; null = tự sinh. */
        public ?string $challengeId = null,
    ) {}
}
