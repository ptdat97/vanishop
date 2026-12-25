<?php

declare(strict_types=1);

namespace Modules\Customer\Application\OtpSenders;

use Illuminate\Support\Facades\Log;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\OtpSender;

/**
 * CHỈ cho môi trường dev: ghi mã vào log. Bật bằng `vanishop.customer.otp.log_sender` (mặc định chỉ khi APP_ENV=local).
 */
final class LogOtpSender implements OtpSender
{
    public function __construct(private readonly bool $enabled) {}

    public function channel(): string
    {
        return 'log';
    }

    public function priority(): int
    {
        return 0;
    }

    public function isAvailable(OtpRecipient $recipient): bool
    {
        return $this->enabled;
    }

    public function send(OtpRecipient $recipient, string $code, OtpPurpose $purpose): ?string
    {
        Log::info("[dev] OTP {$purpose->value} cho {$recipient->phone}: {$code}");

        return null;
    }
}
