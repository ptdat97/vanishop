<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Contracts\CustomerSignIn;

final class NativeCustomerSignIn implements CustomerSignIn
{
    /** Khoá phiên chứa token khách — middleware `vani.customer-session` đọc cùng khoá. */
    public const string TOKEN = 'vani.customer_token';

    public function __construct(private readonly NativeCart $cart) {}

    public function signIn(Request $request, string $token, int $customerId): string
    {
        $request->session()->regenerate();
        $request->session()->put(self::TOKEN, $token);
        self::forget($request); // cookie ghi nhớ của lần đăng nhập trước (có thể là tài khoản khác)
        $this->cart->attachGuestCartTo($customerId);

        return (string) $request->session()->pull('url.intended', LocalizedUrls::route('storefront.account'));
    }

    /** Khách tích "Ghi nhớ đăng nhập": gọi SAU signIn(). */
    public static function remember(string $token): void
    {
        Cookie::queue(Cookie::make(CustomerSessions::REMEMBER_COOKIE, $token, CustomerSessions::REMEMBER_DAYS * 1440, httpOnly: true, sameSite: 'lax'));
    }

    public static function forget(Request $request): void
    {
        if ($request->hasCookie(CustomerSessions::REMEMBER_COOKIE)) {
            Cookie::expire(CustomerSessions::REMEMBER_COOKIE);
        }
    }
}
