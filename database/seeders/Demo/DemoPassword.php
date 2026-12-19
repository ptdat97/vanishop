<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Support\Str;

/**
 * Mật khẩu tài khoản demo: biết trước chỉ ở máy dev và khi chạy test. Môi trường khác (staging) dùng chuỗi ngẫu nhiên —
 * đặt lại qua "Quên mật khẩu" — để không có tài khoản mật khẩu công khai trên máy chủ mở ra ngoài.
 */
final class DemoPassword
{
    public const LOCAL = 'vani-demo-2026';

    public static function value(): string
    {
        return self::isKnown() ? self::LOCAL : Str::random(64);
    }

    public static function isKnown(): bool
    {
        return app()->environment('local', 'testing');
    }
}
