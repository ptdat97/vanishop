<?php

declare(strict_types=1);

namespace Modules\Storefront\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Shared\Support\LocalizedUrls;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Khách để trang thanh toán mở quá hạn phiên rồi bấm "Đặt hàng" (419): chưa đặt đơn, đưa về form với thông tin vừa điền thay
 * vì trang lỗi. Request của JS (`window.vani.request`) giữ mã 419 để tự lấy token mới và thử lại.
 */
final class ExpiredCheckoutRenderer
{
    public function __invoke(HttpException $exception, Request $request): ?RedirectResponse
    {
        $route = (string) $request->route()?->getName();
        if ($exception->getStatusCode() !== 419 || ! $request->isMethod('POST') || ! $request->hasSession()
            || $request->expectsJson() || $request->hasHeader('X-Vani-Checkout-View')
            || ! str_starts_with(LocalizedUrls::baseName($route), 'storefront.checkout')) {
            return null;
        }

        return redirect()->to($request->url())->withInput($request->except('_token', 'idempotency_key'))
            ->withErrors(['business' => __('storefront::messages.checkout_session_expired')]);
    }
}
