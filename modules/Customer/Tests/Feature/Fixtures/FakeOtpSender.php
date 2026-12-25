<?php

declare(strict_types=1);

namespace Modules\Customer\Tests\Feature\Fixtures;

use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\OtpSender;

final class FakeOtpSender implements OtpSender
{
    /** @var array<string, string> phone|purpose => code gần nhất */
    public static array $codes = [];

    public static bool $available = true;

    public function channel(): string
    {
        return 'sms';
    }

    public function priority(): int
    {
        return 100;
    }

    public function isAvailable(OtpRecipient $recipient): bool
    {
        return self::$available;
    }

    public function send(OtpRecipient $recipient, string $code, OtpPurpose $purpose): ?string
    {
        self::$codes[$recipient->phone.'|'.$purpose->value] = $code;

        return 'sms-'.count(self::$codes);
    }
}
