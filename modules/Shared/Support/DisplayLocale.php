<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Modules\Shared\Context\CurrentContext;

/**
 * Định dạng số và ngày trên storefront theo ngôn ngữ đang xem (ADR-061 §6): `vanishop.locale.display.<ngôn ngữ>` ghi đè
 * định dạng của cửa hàng. Ngoài storefront (Admin, job, lệnh) luôn dùng định dạng của cửa hàng, trừ khi nơi gọi
 * nêu ngôn ngữ của người đọc (email gửi khách).
 */
final class DisplayLocale
{
    /**
     * @return array{thousands_separator?: string, decimal_separator?: string, symbol_first?: list<string>, formats?: array<string, string>}
     */
    public static function overrides(?string $locale = null): array
    {
        if ($locale !== null) {
            return (array) config('vanishop.locale.display.'.$locale, []);
        }
        $context = app(CurrentContext::class);
        if (! $context->has() || $context->market() === null || $context->locale() === null) {
            return [];
        }

        return (array) config('vanishop.locale.display.'.$context->locale(), []);
    }
}
