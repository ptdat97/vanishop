<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Shared\Context\ReadOnlyRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * `vani.read-only`: route GET của Storefront không ghi dữ liệu nghiệp vụ (trang giỏ, `/_vani/phien`) chạy trong phạm vi chỉ
 * đọc (`ReadOnlyRequest`, §6b L93). Trang công khai qua cache trang đã có phạm vi này khi render.
 */
final class ReadOnlyStorefrontRequest
{
    public function __construct(private readonly ReadOnlyRequest $scope) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $request->isMethodSafe() ? $this->scope->run(fn (): Response => $next($request)) : $next($request);
    }
}
