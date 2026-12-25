<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts\Data;

/** Mã đã gửi. Không chứa mã. */
final readonly class OtpIssued
{
    public function __construct(
        public string $challengeId,
        public string $channel,
        /** Giây mã còn hiệu lực. */
        public int $expiresIn,
        /** Giây phải đợi trước khi xin mã mới. */
        public int $resendIn,
    ) {}

    /**
     * @return array{challenge_id: string, channel: string, expires_in: int, resend_in: int}
     */
    public function toArray(): array
    {
        return ['challenge_id' => $this->challengeId, 'channel' => $this->channel, 'expires_in' => $this->expiresIn, 'resend_in' => $this->resendIn];
    }
}
