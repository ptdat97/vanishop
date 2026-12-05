<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Illuminate\Routing\Route;
use Illuminate\Routing\UrlGenerator;

/**
 * Storefront phục vụ khách ở đâu (0.5.164, G35/G36): `vanishop.storefront.mode` (`native` | `headless`) và origin công khai
 * `vanishop.storefront.url`. Có origin → URL tuyệt đối của mọi route `storefront.*` (Core và trang plugin) dùng origin đó,
 * cùng đường dẫn — storefront ngoài giữ sơ đồ URL của Blade. URL tương đối, route khác (Admin, API, callback) và
 * `url('/…')` không đổi.
 */
final class StorefrontOrigin
{
    public const string NATIVE = 'native';

    public const string HEADLESS = 'headless';

    private const string ROUTE_PREFIX = 'storefront.';

    public static function url(): ?string
    {
        $url = rtrim((string) config('vanishop.storefront.url', ''), '/');

        return $url === '' ? null : $url;
    }

    public static function mode(): string
    {
        return (string) config('vanishop.storefront.mode', self::NATIVE);
    }

    /** Blade storefront tắt: route web `storefront.*` trả 404. */
    public static function headless(): bool
    {
        return self::mode() === self::HEADLESS;
    }

    /** Route web storefront (Blade) — không phải route Storefront API (`api.storefront.v1.*`). */
    public static function isStorefrontRoute(?Route $route): bool
    {
        return str_starts_with((string) $route?->getName(), self::ROUTE_PREFIX);
    }

    public static function register(UrlGenerator $urls): void
    {
        $urls->formatHostUsing(static function (string $root, mixed $route): string {
            $origin = self::url();

            return $origin !== null && $route instanceof Route && self::isStorefrontRoute($route) ? $origin : $root;
        });
    }

    /**
     * Mã lỗi cấu hình cho vani:security:check và /health: `mode_invalid` (không phải native|headless), `url_missing`
     * (headless thiếu URL), `url_invalid`.
     *
     * @return list<string>
     */
    public static function problems(): array
    {
        $url = self::url();

        return array_keys(array_filter([
            'mode_invalid' => ! in_array(self::mode(), [self::NATIVE, self::HEADLESS], true),
            'url_missing' => self::headless() && $url === null,
            'url_invalid' => $url !== null && filter_var($url, FILTER_VALIDATE_URL) === false,
        ]));
    }
}
