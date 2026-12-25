<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use Modules\Shared\Domain\BusinessRuleViolation;

/** Không phát hoặc không nhận mã một lần. Module gọi đổi sang câu chữ của mình. */
final class OtpRejected extends BusinessRuleViolation
{
    public const string INVALID = 'otp.invalid';

    public const string RATE_LIMITED = 'otp.rate_limited';

    public const string UNAVAILABLE = 'otp.unavailable';

    private function __construct(private readonly string $reason, public readonly int $retryAfter = 0)
    {
        parent::__construct($reason);
    }

    public static function invalid(): self
    {
        return new self(self::INVALID);
    }

    public static function rateLimited(int $retryAfter): self
    {
        return new self(self::RATE_LIMITED, max(1, $retryAfter));
    }

    public static function unavailable(): self
    {
        return new self(self::UNAVAILABLE);
    }

    public function errorCode(): string
    {
        return $this->reason;
    }

    public function status(): int
    {
        return $this->reason === self::RATE_LIMITED ? 429 : 422;
    }

    public function details(): array
    {
        return $this->reason === self::RATE_LIMITED ? ['retry_after' => $this->retryAfter] : [];
    }
}
