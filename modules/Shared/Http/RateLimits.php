<?php

declare(strict_types=1);

namespace Modules\Shared\Http;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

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
     * `vanishop.storefront.trusted_keys` dùng hạn mức riêng theo khoá; không có/sai khoá → theo IP. Máy chủ storefront chỉ
     * gửi khoá với request của chính nó (dựng trang phía server, dữ liệu cache chung); request thay mặt khách (chuyển IP
     * khách qua proxy tin cậy) không gửi khoá để vẫn tính theo IP khách.
     */
    public static function storefront(Request $request, int $maxAttempts, int $trustedMaxAttempts): Limit
    {
        $key = (string) $request->header(self::STOREFRONT_KEY_HEADER, '');
        if ($key !== '') {
            foreach ((array) config('vanishop.storefront.trusted_keys') as $trusted) {
                if (is_string($trusted) && hash_equals($trusted, $key)) {
                    return Limit::perMinute($trustedMaxAttempts)->by('storefront-key:'.hash('sha256', $trusted));
                }
            }
        }

        return self::perMinuteByIp($request, $maxAttempts);
    }
}
