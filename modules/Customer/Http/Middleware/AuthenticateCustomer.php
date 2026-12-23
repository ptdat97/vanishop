<?php

declare(strict_types=1);

namespace Modules\Customer\Http\Middleware;

use Closure;
use Illuminate\Auth\RequestGuard;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Customer\Http\RememberedSignIn;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guard `sanctum` (ADR-057): `Authorization: Bearer <token>`, hoặc token trong phiên web cùng nguồn (ADR-044). `vani.customer` bắt buộc đăng nhập; `vani.customer:optional` cho
 * route dùng được cả khi chưa đăng nhập (giỏ, checkout). Token sai/hết hạn luôn là 401, kể cả ở chế độ optional.
 * Chạy SAU `vani.storefront-context`: giữ locale, chỉ thay actor bằng khách hàng.
 */
final class AuthenticateCustomer
{
    public const string ATTRIBUTE = CustomerSessions::REQUEST_ATTRIBUTE;

    public function __construct(
        private readonly AuthFactory $auth,
        private readonly CurrentContext $context,
        private readonly RememberedSignIn $remembered,
    ) {}

    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        $customer = $this->resolve($request);
        if ($customer === null && $request->bearerToken() !== null) {
            throw CustomerRejected::unauthenticated();
        }
        if ($customer === null) {
            if ($mode === 'optional') {
                return $next($request);
            }
            throw CustomerRejected::unauthenticated();
        }
        $request->attributes->set(self::ATTRIBUTE, $customer);

        $scope = $this->context->has() ? $this->context->scope() : null;
        $this->context->set(new ContextScope(
            new Actor(ActorType::Customer, $customer->id, $customer->public_id),
            $scope?->locale,
        ));

        return $next($request);
    }

    /**
     * Khách đã nhận diện trong request này (`vani.customer-session` chạy trước) hoặc qua guard `sanctum`. Guard nhớ người
     * dùng theo đối tượng guard, nên quên trước khi đọc — mỗi request xác thực lại. Token trong phiên web hết hạn/đã đăng
     * xuất → chưa đăng nhập (như CustomerSession của Blade); Bearer sai → 401 ở `handle()`.
     */
    private function resolve(Request $request): ?Customer
    {
        $identified = $request->attributes->get(self::ATTRIBUTE);
        if ($identified instanceof Customer) {
            return $identified;
        }
        if ($request->bearerToken() === null && $request->hasSession()) {
            $this->remembered->restore($request);
        }
        $guard = $this->auth->guard('sanctum');
        if ($guard instanceof RequestGuard) {
            $guard->forgetUser();
        }
        $customer = $guard->user();

        return $customer instanceof Customer ? $customer : null;
    }

    /**
     * Token của phiên đang gọi: Bearer, hoặc token trong phiên web cùng nguồn (cũng là nguồn token của guard `sanctum`).
     */
    public static function token(Request $request): string
    {
        $token = (string) $request->bearerToken();
        if ($token === '' && $request->hasSession()) {
            $token = (string) $request->session()->get(CustomerSession::SESSION_KEY, '');
        }

        return $token;
    }

    public static function customer(Request $request): Customer
    {
        $customer = $request->attributes->get(self::ATTRIBUTE);

        return $customer instanceof Customer ? $customer : throw CustomerRejected::unauthenticated();
    }
}
