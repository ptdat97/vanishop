<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Shared\Support\StorefrontOrigin;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chế độ headless (0.5.164, G35): route web `storefront.*` (trang Blade của Core và plugin, form POST, sitemap, robots,
 * `/_vani/*`) trả 404. Route vẫn đăng ký để sinh URL (cùng đường dẫn trên `VANI_STOREFRONT_URL`, G36). Gắn cuối nhóm `web`.
 */
final class StorefrontWebMode
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(StorefrontOrigin::headless() && StorefrontOrigin::isStorefrontRoute($request->route()), 404);

        return $next($request);
    }
}
