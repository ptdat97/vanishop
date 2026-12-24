<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Closure;

/**
 * Ngôn ngữ đã cài (có bộ đường dẫn storefront trong `vanishop.locale.paths`, đi kèm bản dịch giao diện) và ngôn ngữ đang bật.
 * Route đăng ký cho mọi ngôn ngữ đã cài, nên bật/tắt ở Admin (`StoreLanguages`) có hiệu lực ngay, không phải dựng lại cache
 * route; trang của ngôn ngữ đang tắt trả 404. Nơi khác hỏi ngôn ngữ đang bật qua `StoreLocale`.
 */
final class InstalledLocales
{
    /** @var (Closure(): (array<string, bool>|null))|null lựa chọn trong Admin theo mã ngôn ngữ; null = đang khởi động, coi mọi ngôn ngữ đã cài là bật */
    private static ?Closure $choices = null;

    /**
     * @param  (Closure(): (array<string, bool>|null))|null  $choices
     */
    public static function useChoices(?Closure $choices): void
    {
        self::$choices = $choices;
    }

    /**
     * Mặc định đứng đầu.
     *
     * @return non-empty-list<string>
     */
    public static function codes(): array
    {
        return array_values(array_unique([self::default(), ...self::initial(), ...array_map('strval', array_keys((array) config('vanishop.locale.paths', [])))]));
    }

    /**
     * Ngôn ngữ đang bật: ngôn ngữ mặc định luôn bật; ngôn ngữ khác theo Admin, chưa chọn thì theo `vanishop.locale.supported`.
     *
     * @return non-empty-list<string>
     */
    public static function enabled(): array
    {
        $choices = self::$choices === null ? [] : (self::$choices)();
        if ($choices === null) {
            return self::codes();
        }
        $initial = self::initial();

        return array_values(array_filter(self::codes(), fn (string $code): bool => $code === self::default() || ($choices[$code] ?? in_array($code, $initial, true))));
    }

    private static function default(): string
    {
        return (string) (config('vanishop.locale.default') ?? config('app.fallback_locale'));
    }

    /**
     * @return list<string>
     */
    private static function initial(): array
    {
        return array_values(array_map('strval', (array) config('vanishop.locale.supported', [])));
    }
}
