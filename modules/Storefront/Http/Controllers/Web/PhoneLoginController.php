<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Web;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Customer\Contracts\Requests\PhoneCodeRequest;
use Modules\Customer\Contracts\Requests\PhoneLoginRequest;
use Modules\Shared\Http\PendingCode;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Application\Menus\MenuPresenter;
use Modules\Storefront\Application\PolicyDocuments;
use Modules\Storefront\Application\SignedInCustomer;
use Modules\Storefront\Contracts\CustomerSignIn;

/**
 * Đăng nhập bằng mã gửi tới SĐT: nhập số → nhập mã, cùng một trang. Lần xác thực đang chờ nằm trong phiên, không đưa ra HTML.
 */
final class PhoneLoginController
{
    private const string PENDING = 'vani.phone_login';

    /** Mã đúng, số chưa có tài khoản: hiện ô đồng ý điều khoản, giữ mã đã nhập. */
    private const string ASK_TERMS = 'vani.phone_login_terms';

    public function __construct(
        private readonly CustomerSessions $sessions,
        private readonly CustomerSignIn $signIn,
        private readonly SignedInCustomer $signedIn,
        private readonly MenuPresenter $menus,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if ($this->signedIn->current($request) !== null) {
            return redirect()->to(LocalizedUrls::route('storefront.account'));
        }
        if (! $this->sessions->phoneLoginEnabled()) {
            return redirect()->to(LocalizedUrls::route('storefront.account.login'));
        }
        $pending = $request->boolean('change') ? null : PendingCode::get($request->session(), self::PENDING);

        $askTerms = $pending !== null && $request->session()->get(self::ASK_TERMS) === true;

        return view('theme::pages.account.login-phone', [
            'askTerms' => $askTerms,
            'policies' => $askTerms ? $this->menus->items(PolicyDocuments::LOCATION, App::getLocale()) ?? [] : [],
            'phone' => $pending?->phone,
            'resendIn' => $pending?->resendIn() ?? 0,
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
        PendingCode::put($request->session(), self::PENDING, $issued, $phone);

        return redirect()->to($page);
    }

    public function verify(PhoneLoginRequest $request): RedirectResponse
    {
        $pending = PendingCode::get($request->session(), self::PENDING);
        $page = LocalizedUrls::route('storefront.account.login.phone');
        if ($pending === null) {
            return redirect()->to($page)->withErrors(['phone' => __('customer::messages.otp_invalid')]);
        }
        $data = $request->validated();
        try {
            $session = $this->sessions->loginWithCode($pending->challengeId, $data['code'], 'web', (bool) ($data['accept_terms'] ?? false), (string) $request->ip());
        } catch (CustomerRejected $exception) {
            if ($exception->errorCode() === CustomerRejected::TERMS_REQUIRED) {
                return redirect()->to($page)->withInput(['code' => $data['code']])->with(self::ASK_TERMS, true)->withErrors(['accept_terms' => $exception->getMessage()]);
            }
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
}
