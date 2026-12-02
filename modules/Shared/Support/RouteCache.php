<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Illuminate\Support\Facades\Artisan;

/**
 * Dựng lại file cache PHP khi đổi cấu hình lúc chạy (Admin), không chờ deploy.
 *
 * Production chạy `php artisan optimize` (route cache) và thường bật opcache với `validate_timestamps=0`: route mới của
 * plugin vừa cài hay đường dẫn Admin vừa đổi không có hiệu lực cho tới khi dựng lại route cache, và worker PHP-FPM vẫn
 * dùng bản biên dịch cũ của file vừa ghi cho tới khi file bị loại khỏi opcache. Lệnh chạy từ CLI không loại được opcache
 * của PHP-FPM (bộ nhớ riêng) — sau lệnh CLI vẫn phải reload PHP-FPM như khi deploy.
 */
final class RouteCache
{
    /**
     * Ứng dụng đang dùng route cache → dựng lại để route mới có hiệu lực ngay ở request kế tiếp.
     */
    public static function rebuildIfCached(): void
    {
        if (! app()->routesAreCached()) {
            return;
        }

        Artisan::call('route:cache');
        self::forgetCompiled(app()->getCachedRoutesPath());
    }

    /**
     * Loại file PHP vừa ghi lại khỏi opcache (mọi worker PHP-FPM dùng chung bộ nhớ opcache).
     */
    public static function forgetCompiled(string $path): void
    {
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }
    }
}
