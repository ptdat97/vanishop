<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Illuminate\Database\Eloquent\Model;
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
     *
     * `route:cache` dựng một ứng dụng mới trong cùng tiến trình để đọc route. Laravel trả Facade và Container về ứng dụng
     * đang chạy nhưng không trả bộ phân giải kết nối và event dispatcher tĩnh của Eloquent: không giữ lại thì phần còn lại
     * của request/lệnh ghi Eloquent trên kết nối khác — ngoài transaction đang mở, và chờ khoá của chính mình (gặp khi
     * DemoSeeder cài plugin trên stack có route cache, 2026-12-03).
     */
    public static function rebuildIfCached(): void
    {
        if (! app()->routesAreCached()) {
            return;
        }

        $resolver = Model::getConnectionResolver();
        $dispatcher = Model::getEventDispatcher();
        try {
            Artisan::call('route:cache');
        } finally {
            Model::setConnectionResolver($resolver);
            if ($dispatcher !== null) {
                Model::setEventDispatcher($dispatcher);
            }
        }
        CompiledPhpFiles::changed(app()->getCachedRoutesPath());
    }
}
