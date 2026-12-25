<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Web;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Customer\Contracts\Requests\PhoneCodeRequest;
use Modules\Customer\Contracts\Requests\PhoneLoginRequest;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Application\SignedInCustomer;
use Modules\Storefront\Contracts\CustomerSignIn;

/**
 * Đăng nhập bằng mã gửi tới SĐT: nhập số → nhập mã, cùng một trang. Lần xác thực đang chờ nằm trong phiên, không đưa ra HTML.
 */
final class PhoneLoginController
{
    private const string PENDING = 'vani.phone_login';

    public function __construct(
        private readonly CustomerSessions $sessions,
        private readonly CustomerSignIn $signIn,
        private readonly SignedInCustomer $signedIn,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if ($this->signedIn->current($request) !== null) {
            return redirect()->to(LocalizedUrls::route('storefront.account'));
        }
        if (! $this->sessions->phoneLoginEnabled()) {
            return redirect()->to(LocalizedUrls::route('storefront.account.login'));
        }
        $pending = $request->boolean('change') ? null : $this->pending($request);

        return view('theme::pages.account.login-phone', [
            'phone' => $pending['phone'] ?? null,
            'resendIn' => $pending === null ? 0 : max(0, $pending['resend_at'] - now()->getTimestamp()),
        ]);
    }

    public function sendCode(PhoneCodeRequest $request): RedirectResponse
    {
        $phone = (string) $request->validated()['phone'];
        $page = LocalizedUrls::route('storefront.account.login.phone');
        try {
            $issued = $this->sessions->requestLoginCode($phone, (string) $request->ip());
        } catch (CustomerRejected $exception) {
            return redirect()->to($page)->withInput()->withErrors(['phone' => $exception->getMessage()]);
        }
        $now = now()->getTimestamp();
        $request->session()->put(self::PENDING, [
            'challenge_id' => $issued->challengeId, 'phone' => $phone, 'resend_at' => $now + $issued->resendIn, 'expires_at' => $now + $issued->expiresIn,
        ]);

        return redirect()->to($page);
    }

    public function verify(PhoneLoginRequest $request): RedirectResponse
    {
        $pending = $this->pending($request);
        $page = LocalizedUrls::route('storefront.account.login.phone');
        if ($pending === null) {
            return redirect()->to($page)->withErrors(['phone' => __('customer::messages.otp_invalid')]);
        }
        try {
            $session = $this->sessions->loginWithCode($pending['challenge_id'], $request->validated()['code'], 'web');
        } catch (CustomerRejected $exception) {
            if ($exception->errorCode() === 'customer.otp_invalid') {
                return redirect()->to($page)->withErrors(['code' => $exception->getMessage()]);
            }
            // Mã đúng nhưng không vào được bằng cách này: mã đã dùng, đưa khách về trang đăng nhập kèm lý do.
            $request->session()->forget(self::PENDING);

            return redirect()->to(LocalizedUrls::route('storefront.account.login'))->withErrors(['business' => $exception->getMessage()]);
        }
        $request->session()->forget(self::PENDING);

        return redirect()->to($this->signIn->signIn($request, $session['token'], $session['customer']->id));
    }

    /**
     * @return array{challenge_id: string, phone: string, resend_at: int, expires_at: int}|null
     */
    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING);

        return is_array($pending) && $pending['expires_at'] > now()->getTimestamp() ? $pending : null;
    }
}
