<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Http\Request;
use Modules\Customer\Contracts\Customers;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Customer\Contracts\Data\CustomerData;

/**
 * Khách đăng nhập của trang tài khoản (storefront native). Middleware `vani.customer-session` đã xác thực token trong phiên
 * của request này → đọc khách theo id, không xác thực token lần nữa; route không qua middleware → xác thực token.
 */
final class SignedInCustomer
{
    public function __construct(
        private readonly CustomerSessions $sessions,
        private readonly Customers $customers,
    ) {}

    public function current(Request $request): ?CustomerData
    {
        $identified = $request->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE);
        if (is_object($identified) && isset($identified->id)) {
            return $this->customers->find((int) $identified->id);
        }
        $token = (string) $request->session()->get(NativeCustomerSignIn::TOKEN, '');

        return $token === '' ? null : $this->sessions->authenticate($token);
    }
}
