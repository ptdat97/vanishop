<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Illuminate\Support\Facades\Artisan;

/**
 * Dựng lại route cache khi đổi cấu hình lúc chạy (Admin hoặc lệnh CLI), không chờ deploy.
 *
 * Production chạy `php artisan optimize` (route cache): route mới của plugin vừa cài hay đường dẫn Admin vừa đổi không có
 * hiệu lực cho tới khi dựng lại route cache. File mới ghi được báo cho PHP-FPM qua CompiledPhpFiles (opcache).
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
        CompiledPhpFiles::changed(app()->getCachedRoutesPath());
    }
}
