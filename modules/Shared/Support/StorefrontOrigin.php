<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Closure;
use Illuminate\Routing\Route;
use Illuminate\Routing\UrlGenerator;

/**
 * Cấu hình storefront từ Admin, với mặc định từ môi trường. URL tuyệt đối của route `storefront.*` dùng origin
 * công khai đã cấu hình và giữ đường dẫn của Blade.
 */
final class StorefrontOrigin
{
    public const string NATIVE = 'native';

    public const string HEADLESS = 'headless';

    public const string MODE_SETTING = 'storefront.mode';

    public const string URL_SETTING = 'storefront.url';

    public const string KEYS_SETTING = 'storefront_trusted_keys';

    private const string ROUTE_PREFIX = 'storefront.';

    /** @param  Closure(string, mixed): mixed  $setting */
    public function __construct(private readonly Closure $setting) {}

    public static function url(): ?string
    {
        // Blade dùng URL tích hợp khi storefront được quản lý trong Admin. Cấu hình chỉ từ .env giữ hành vi cũ.
        if (! self::headless() && (self::setting(self::MODE_SETTING, null) !== null || self::setting(self::URL_SETTING, null) !== null)) {
            return null;
        }

        $url = self::configuredUrl();

        return $url !== null && self::approvedUrl($url) ? $url : null;
    }

    public static function configuredUrl(): ?string
    {
        $url = rtrim((string) self::setting(self::URL_SETTING, config('vanishop.storefront.url')), '/');

        return $url === '' ? null : $url;
    }

    public static function mode(): string
    {
        return (string) self::setting(self::MODE_SETTING, config('vanishop.storefront.mode', self::NATIVE));
    }

    /** @return list<string> */
    public static function trustedKeyHashes(): array
    {
        return StorefrontKeys::hashes(self::setting(self::KEYS_SETTING, config('vanishop.storefront.trusted_keys', [])));
    }

    public static function validUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($url);

        return in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && ! isset($parts['user']) && ! isset($parts['pass'])
            && ! isset($parts['query']) && ! isset($parts['fragment'])
            && trim($parts['path'] ?? '', '/') === '';
    }

    public static function approvedUrl(string $url): bool
    {
        if (! self::validUrl($url)) {
            return false;
        }
        if (! app()->isProduction()) {
            return true;
        }

        $origin = strtolower(rtrim($url, '/'));
        $approved = array_map(fn (string $value): string => strtolower(rtrim($value, '/')), (array) config('vanishop.storefront.allowed_origins', []));
        $legacy = config('vanishop.storefront.url');
        if (is_string($legacy)) {
            $approved[] = strtolower(rtrim($legacy, '/'));
        }

        return str_starts_with($origin, 'https://') && in_array($origin, $approved, true);
    }

    private static function setting(string $key, mixed $default): mixed
    {
        return (app(self::class)->setting)($key, $default);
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
            return $route instanceof Route && self::isStorefrontRoute($route) ? self::url() ?? $root : $root;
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
        $url = self::configuredUrl();

        return array_keys(array_filter([
            'mode_invalid' => ! in_array(self::mode(), [self::NATIVE, self::HEADLESS], true),
            'url_missing' => self::headless() && $url === null,
            'url_invalid' => $url !== null && ! self::validUrl($url),
            'url_unapproved' => $url !== null && self::validUrl($url) && ! self::approvedUrl($url),
        ]));
    }
}
