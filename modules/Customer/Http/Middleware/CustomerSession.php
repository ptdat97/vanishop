<?php

declare(strict_types=1);

namespace Modules\Customer\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Customer\Application\AuthService;
use Modules\Customer\Http\RememberedSignIn;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Support\LocalizedUrls;
use Symfony\Component\HttpFoundation\Response;

/**
 * Native storefront: token khách lưu trong phiên web (`vani.customer_token`). Có token hợp lệ → actor là khách
 * (giỏ/checkout gắn khách như Storefront API). `vani.customer-session:required` → chưa đăng nhập thì về trang đăng nhập.
 */
final class CustomerSession
{
    public const string SESSION_KEY = 'vani.customer_token';

    /** Băm token đã xác thực trong request: route lồng hai nhóm (`vani.customer-session` rồi `:required`) không xác thực lại. */
    private const string RESOLVED_TOKEN = 'vani.customer_session.resolved';

    public function __construct(
        private readonly AuthService $auth,
        private readonly CurrentContext $context,
        private readonly RememberedSignIn $remembered,
    ) {}

    public function handle(Request $request, Closure $next, string $mode = 'optional'): Response
    {
        $this->remembered->restore($request);
        $token = (string) $request->session()->get(self::SESSION_KEY, '');
        $customer = $token === '' ? null : ($this->resolved($request, $token) ?? $this->auth->authenticate($token));

        if ($customer === null) {
            if ($token !== '') {
                $request->session()->forget(self::SESSION_KEY);
            }
            if ($mode === 'required') {
                return redirect()->guest(LocalizedUrls::route('storefront.account.login'));
            }

            return $next($request);
        }

        $request->attributes->set(AuthenticateCustomer::ATTRIBUTE, $customer);
        $request->attributes->set(self::RESOLVED_TOKEN, hash('sha256', $token));
        $actor = new Actor(ActorType::Customer, $customer->id, $customer->public_id);
        $this->context->set($this->context->has() ? $this->context->scope()->withActor($actor) : new ContextScope($actor));

        return $next($request);
    }

    private function resolved(Request $request, string $token): ?Customer
    {
        $customer = $request->attributes->get(AuthenticateCustomer::ATTRIBUTE);

        return $customer instanceof Customer && $request->attributes->get(self::RESOLVED_TOKEN) === hash('sha256', $token) ? $customer : null;
    }
}
