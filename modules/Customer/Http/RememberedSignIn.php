<?php

declare(strict_types=1);

namespace Modules\Customer\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Modules\Customer\Application\AuthService;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Customer\Http\Middleware\CustomerSession;

/**
 * "Ghi nhớ đăng nhập": phiên web đã hết hạn nhưng trình duyệt còn cookie `vani_remember` → đưa token khách trở lại phiên. Token vẫn
 * do máy chủ quyết định: đã đăng xuất, đổi/đặt lại mật khẩu, khoá hay xoá tài khoản thì cookie vô hiệu và bị xoá.
 */
final class RememberedSignIn
{
    public function __construct(private readonly AuthService $auth) {}

    public function restore(Request $request): void
    {
        $token = $request->cookie(CustomerSessions::REMEMBER_COOKIE);
        if ($token === null || $request->session()->has(CustomerSession::SESSION_KEY)) {
            return;
        }
        if (! is_string($token) || $this->auth->authenticate($token) === null) {
            $request->cookies->remove(CustomerSessions::REMEMBER_COOKIE); // cùng request không kiểm lại
            Cookie::expire(CustomerSessions::REMEMBER_COOKIE);

            return;
        }
        $request->session()->regenerate(); // như đăng nhập: chống session fixation
        $request->session()->put(CustomerSession::SESSION_KEY, $token);
    }
}
