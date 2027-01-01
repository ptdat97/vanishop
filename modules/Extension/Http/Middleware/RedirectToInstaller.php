<?php

declare(strict_types=1);

namespace Modules\Extension\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Shared\Support\InstallState;
use Symfony\Component\HttpFoundation\Response;

/** Bản chưa cài: mọi địa chỉ dẫn về trang cài đặt, vì nhóm `web` chưa có APP_KEY để mở phiên. */
final class RedirectToInstaller
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! InstallState::isOpen() || $request->is('install', 'up')) {
            return $next($request);
        }
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => __('shared::errors.http.503')], 503);
        }

        // Đường dẫn tương đối: APP_URL chưa đặt nên url() còn trỏ về localhost.
        return new RedirectResponse($request->getBaseUrl().'/install', 302, ['Cache-Control' => 'no-store']);
    }
}
