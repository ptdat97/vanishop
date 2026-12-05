<?php

declare(strict_types=1);

namespace Modules\Shared\Http;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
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

    /**
     * Hạn mức chung của Storefront API (0.5.162, G23). Request có header `X-Vani-Storefront-Key` khớp
     * cài đặt khoá máy chủ storefront dùng hạn mức riêng theo khoá; không có/sai khoá → theo IP. Máy chủ storefront chỉ
     * gửi khoá với request của chính nó (dựng trang phía server, dữ liệu cache chung); request thay mặt khách (chuyển IP
     * khách qua proxy tin cậy) không gửi khoá để vẫn tính theo IP khách.
     */
    public static function storefront(Request $request, int $maxAttempts, int $trustedMaxAttempts): Limit
    {
        $trusted = self::trustedStorefrontKey($request);

        return $trusted === null
            ? self::perMinuteByIp($request, $maxAttempts)
            : Limit::perMinute($trustedMaxAttempts)->by('storefront-key:'.hash('sha256', $trusted));
    }

    /** Khoá `X-Vani-Storefront-Key` của request nếu khớp cài đặt khoá máy chủ storefront, ngược lại null. */
    public static function trustedStorefrontKey(Request $request): ?string
    {
        $key = (string) $request->header(self::STOREFRONT_KEY_HEADER, '');
        if ($key === '') {
            return null;
        }

        foreach ((array) StorefrontOrigin::trustedKeys() as $trusted) {
            if (is_string($trusted) && hash_equals($trusted, $key)) {
                return $trusted;
            }
        }

        return null;
    }
}
