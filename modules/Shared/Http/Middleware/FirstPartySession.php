<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Storefront API nhận phiên web của chính website (ADR-044 §4): request CÙNG NGUỒN (trình duyệt báo
 * `Sec-Fetch-Site: same-origin`, hoặc `Origin`/`Referer` khớp origin request) và không mang `Authorization` thì chạy phiên
 * web như trang Blade — JS của theme gọi API mà không phải giữ token trong JavaScript. Request ghi (POST/PUT/PATCH/DELETE)
 * qua kiểm CSRF của Laravel: `Sec-Fetch-Site: same-origin` (trình duyệt tự đặt, trang khác nguồn không giả được) là đủ;
 * nếu chỉ có `Origin`/`Referer` thì phải kèm token của phiên (`X-CSRF-TOKEN`/`_token`). Client khác (app, headless, đối tác)
 * vẫn dùng Bearer/cart token như cũ; request khác nguồn không bao giờ mở phiên. Đặt ĐẦU nhóm route Storefront API, trước
 * middleware nhận diện khách.
 */
final class FirstPartySession
{
    public function __construct(private readonly Container $container) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->headers->has('Authorization') || ! self::sameOrigin($request)) {
            return $next($request);
        }

        $pipes = [EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class];
        if (! $request->isMethodSafe()) {
            $pipes[] = ValidateCsrfToken::class;
        }

        return (new Pipeline($this->container))->send($request)->through($pipes)->then($next);
    }

    public static function sameOrigin(Request $request): bool
    {
        $site = (string) $request->headers->get('Sec-Fetch-Site', '');
        if ($site !== '') {
            return $site === 'same-origin';
        }
        $origin = (string) $request->headers->get('Origin', '');
        if ($origin !== '') {
            return self::matchesOrigin($request, $origin);
        }
        $referer = (string) $request->headers->get('Referer', '');

        return $referer !== '' && self::matchesOrigin($request, $referer);
    }

    private static function matchesOrigin(Request $request, string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return false;
        }

        $scheme = strtolower($parts['scheme']);
        $defaultPort = $scheme === 'https' ? 443 : ($scheme === 'http' ? 80 : null);
        $port = $parts['port'] ?? $defaultPort;

        return $scheme === $request->getScheme()
            && strcasecmp($parts['host'], $request->getHost()) === 0
            && $port === $request->getPort();
    }
}
