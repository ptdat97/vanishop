<?php

declare(strict_types=1);

namespace Modules\Shared\Http;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Modules\Shared\Contracts\Metrics;
use Modules\Shared\Support\StorefrontKeys;
use Modules\Shared\Support\StorefrontOrigin;

/**
 * Giới hạn tần suất theo IP cho các route công khai. IP máy phát tải (`VANI_LOAD_TEST_IPS`, scripts/load) được bỏ qua
 * giới hạn để load test đo được năng lực thật — CHỈ ngoài production (ở production danh sách bị bỏ qua và
 * `vani:security:check` báo lỗi nếu còn đặt).
 */
final class RateLimits
{
    public static function perMinuteByIp(Request $request, int $maxAttempts, string $prefix = ''): Limit
    {
        $ip = (string) $request->ip();
        if (! app()->isProduction() && in_array($ip, (array) config('vanishop.load_test.bypass_ips'), true)) {
            return Limit::none();
        }

        return Limit::perMinute($maxAttempts)->by($prefix.$ip);
    }

    public const string STOREFRONT_KEY_HEADER = 'X-Vani-Storefront-Key';

    private const array PUBLIC_READS = [
        'api.storefront.v1.search.suggestions',
        'api.storefront.v1.address.provinces',
        'api.storefront.v1.address.wards',
        'api.storefront.v1.auth.social.index',
    ];

    public static function storefront(Request $request, int $maxAttempts, int $trustedMaxAttempts): Limit
    {
        $trusted = null;
        if (self::publicRead($request)) {
            $trusted = self::trustedStorefrontKey($request);
            $state = $trusted !== null ? 'matched' : ($request->headers->has(self::STOREFRONT_KEY_HEADER) ? 'invalid' : 'missing');
            app(Metrics::class)->increment('storefront.server_key', key: $state);
            if ($trusted !== null) {
                StorefrontKeys::recordUse($trusted);
            }
        }

        return $trusted === null
            ? self::perMinuteByIp($request, $maxAttempts)
            : Limit::perMinute($trustedMaxAttempts)->by('storefront-key:'.$trusted);
    }

    private static function publicRead(Request $request): bool
    {
        $route = $request->route();

        return in_array($request->method(), ['GET', 'HEAD'], true)
            && (! app()->isProduction() || $request->isSecure())
            && $route instanceof Route
            && ! $request->headers->has('Authorization')
            && ! $request->headers->has('X-Vani-Cart-Token')
            && ! $request->headers->has('X-Vani-Order-Token')
            && ! $request->cookies->has((string) config('session.cookie'))
            && (in_array('vani.api-cache', $route->gatherMiddleware(), true) || in_array($route->getName(), [...self::PUBLIC_READS, ...(array) config('vanishop.storefront.trusted_read_routes', [])], true));
    }

    /** Digest of the matching server key. */
    private static function trustedStorefrontKey(Request $request): ?string
    {
        $key = $request->header(self::STOREFRONT_KEY_HEADER);
        if (! is_string($key) || strlen($key) < 32 || strlen($key) > 2048) {
            return null;
        }

        $digest = hash('sha256', $key);
        foreach (StorefrontOrigin::trustedKeyHashes() as $trusted) {
            if (hash_equals($trusted, $digest)) {
                return $trusted;
            }
        }

        return null;
    }
}
