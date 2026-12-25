<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Otp;

/** Giới hạn của một nhóm tài khoản (`vanishop.customer.otp`, `vanishop.admin.otp`). */
final readonly class OtpLimits
{
    public function __construct(
        /** Số mã tối đa cho một `subject` trong cửa sổ `window`. */
        public int $perPhone,
        public int $perIp,
        /** Giây. */
        public int $window,
        /** Giây mã còn hiệu lực. */
        public int $ttl,
        public int $maxAttempts,
        /** Giây giữa hai lần xin mã. */
        public int $cooldown,
    ) {}

    /**
     * @param  array<string, mixed>  $config
     */
    public static function fromArray(array $config): self
    {
        return new self(
            (int) ($config['per_phone'] ?? 3), (int) ($config['per_ip'] ?? 10), (int) ($config['window'] ?? 600), (int) ($config['ttl'] ?? 300),
            (int) ($config['max_attempts'] ?? 5), (int) ($config['cooldown'] ?? 60),
        );
    }
}
