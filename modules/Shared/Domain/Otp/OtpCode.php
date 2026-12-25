<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Otp;

/**
 * Mã một lần 6 số. Hiệu lực và số lần thử: {@see OtpLimits}.
 */
final class OtpCode
{
    public const int LENGTH = 6;

    public static function generate(): string
    {
        return str_pad((string) random_int(0, 10 ** self::LENGTH - 1), self::LENGTH, '0', STR_PAD_LEFT);
    }

    /**
     * HMAC với khoá bí mật của ứng dụng: lộ bảng mã không đủ để dò mã 6 số. `$binding` gắn mã với đúng một lần xác thực.
     */
    public static function hash(string $secret, string $binding, string $code): string
    {
        return hash_hmac('sha256', $binding.'|'.$code, $secret);
    }

    public static function isWellFormed(string $code): bool
    {
        return preg_match('/^\d{'.self::LENGTH.'}$/', $code) === 1;
    }
}
