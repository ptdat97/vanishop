<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Customer\Contracts\CustomerAccounts;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Shared\Support\LocalizedUrls;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cửa hàng đổi chính sách quan trọng: khách đọc và đồng ý lại rồi mới dùng tiếp tài khoản. Route vẫn mở khi chưa đồng ý (đơn hàng,
 * tắt nhận tin, tải dữ liệu, xoá tài khoản, đăng xuất) không gắn middleware này. Chạy SAU `vani.customer-session:required`.
 */
final class RequireAcceptedTerms
{
    public function __construct(private readonly CustomerAccounts $accounts) {}

    public function handle(Request $request, Closure $next): Response
    {
        $customer = $request->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE);
        if (is_object($customer) && isset($customer->id) && $this->accounts->mustAcceptTerms((int) $customer->id)) {
            return redirect()->guest(LocalizedUrls::route('storefront.account.terms'));
        }

        return $next($request);
    }
}
