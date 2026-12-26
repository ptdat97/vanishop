<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Web;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Modules\Customer\Contracts\CustomerAccounts;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Customer\Contracts\Data\CustomerData;
use Modules\Customer\Contracts\Requests\AcceptTermsRequest;
use Modules\Customer\Contracts\Requests\AddressRequest;
use Modules\Customer\Contracts\Requests\ConsentRequest;
use Modules\Customer\Contracts\Requests\DeleteAccountRequest;
use Modules\Customer\Contracts\Requests\PasswordRequest;
use Modules\Customer\Contracts\Requests\PhoneVerificationRequest;
use Modules\Customer\Contracts\Requests\ProfileRequest;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StoreClock;
use Modules\Storefront\Application\AddressOptions;
use Modules\Storefront\Application\NativeCustomerSignIn;
use Modules\Storefront\Application\ShipTo;
use Modules\Storefront\Application\SignedInCustomer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Tài khoản khách trên native storefront: sửa hồ sơ, đặt/đổi mật khẩu, sổ địa chỉ (thêm/sửa/xoá/mặc định), xoá
 * tài khoản (OTP tới SĐT của tài khoản; còn đơn/đổi trả đang xử lý thì chưa xoá được).
 * Tỉnh → phường: JS tải danh sách phường/xã qua Storefront API.
 */
final class AccountSettingsController
{
    /** Phiên (flash): vừa gửi mã xác minh SĐT, trang hồ sơ hiện ô nhập mã. */
    private const string PHONE_CODE_SENT = 'phone_code_sent';

    public function __construct(
        private readonly CustomerSessions $sessions,
        private readonly CustomerAccounts $accounts,
        private readonly AddressOptions $addressOptions,
        private readonly SignedInCustomer $signedIn,
        private readonly ShipTo $shipTo,
    ) {}

    public function profile(Request $request): View
    {
        $customer = $this->required($request);

        return view('theme::pages.account.profile', [
            'customer' => $customer,
            'marketingEmail' => $this->accounts->marketingConsent($customer->id, 'email'),
            'canVerifyPhone' => $this->accounts->canVerifyPhone($customer),
            'phoneCodeSent' => (bool) $request->session()->get(self::PHONE_CODE_SENT, false),
        ]);
    }

    /** Đọc và đồng ý chính sách mới (middleware `vani.terms-accepted` đưa tới đây). */
    public function terms(Request $request): View|RedirectResponse
    {
        $terms = $this->accounts->terms($this->required($request)->id, App::getLocale());
        if (! $terms['required']) {
            return redirect()->to(LocalizedUrls::route('storefront.account'));
        }

        return view('theme::pages.account.terms', ['terms' => $terms['current']]);
    }

    public function acceptTerms(AcceptTermsRequest $request): RedirectResponse
    {
        $this->accounts->acceptTerms($this->required($request)->id, (int) $request->validated('version'), 'storefront:account', $request->ip());

        return redirect()->intended(LocalizedUrls::route('storefront.account'))->with('status', __('storefront::messages.terms_accepted'));
    }

    /** Bật/tắt nhận ưu đãi qua email trong trang hồ sơ. */
    public function updateMarketing(ConsentRequest $request): RedirectResponse
    {
        $customer = $this->required($request);
        $data = $request->validated();
        $granted = (bool) $data['granted'];
        $this->accounts->setMarketingConsent($customer->id, $data['channel'], $granted, 'storefront:account', $request->ip());

        return redirect()->to(LocalizedUrls::route('storefront.account.profile'))
            ->with('status', __($granted ? 'storefront::messages.marketing_subscribed' : 'storefront::messages.marketing_unsubscribed'));
    }

    /** Link huỷ nhận tin trong email (đã kiểm chữ ký): hỏi lại trước khi huỷ. */
    public function unsubscribeForm(Request $request): View
    {
        return view('theme::pages.account.unsubscribe', ['action' => $request->fullUrl(), 'done' => false]);
    }

    public function unsubscribe(Request $request, string $customer, string $channel): View
    {
        abort_unless($this->accounts->unsubscribe($customer, $channel, $request->ip()), 404);

        return view('theme::pages.account.unsubscribe', ['action' => null, 'done' => true]);
    }

    public function updateProfile(ProfileRequest $request): RedirectResponse
    {
        $customer = $this->required($request);
        $updated = $this->accounts->updateProfile($customer->id, $request->validated());
        // Đổi/thêm email → gửi link xác minh tới email mới (L40); quá số lần gửi thì vẫn lưu hồ sơ.
        $status = __('storefront::messages.profile_saved');
        if ($updated->email !== null && $updated->email !== $customer->email) {
            try {
                $this->sessions->sendEmailVerification($customer->id);
                $status .= ' '.__('customer::messages.email_verification_sent', ['email' => $updated->email]);
            } catch (CustomerRejected) {
                // Đã gửi quá nhiều link tới địa chỉ này — khách bấm "Gửi lại" sau.
            }
        }

        return redirect()->to(LocalizedUrls::route('storefront.account.profile'))->with('status', $status);
    }

    public function resendEmailVerification(Request $request): RedirectResponse
    {
        $customer = $this->required($request);
        if (! $this->sessions->sendEmailVerification($customer->id)) {
            throw CustomerRejected::emailAlreadyVerified();
        }

        return redirect()->to(LocalizedUrls::route('storefront.account.profile'))->with('status', __('customer::messages.email_verification_sent', ['email' => $customer->email]));
    }

    /** Gửi mã xác minh SĐT trên hồ sơ. */
    public function sendPhoneCode(Request $request): RedirectResponse
    {
        $customer = $this->required($request);
        $this->accounts->requestPhoneCode($customer->id, (string) $request->ip());

        return redirect()->to(LocalizedUrls::route('storefront.account.profile'))->with(self::PHONE_CODE_SENT, true);
    }

    public function verifyPhone(PhoneVerificationRequest $request): RedirectResponse
    {
        $page = redirect()->to(LocalizedUrls::route('storefront.account.profile'));
        try {
            $this->accounts->verifyPhone($this->required($request)->id, $request->validated()['code']);
        } catch (CustomerRejected $exception) {
            return $page->with(self::PHONE_CODE_SENT, true)->withErrors(['code' => $exception->getMessage()]);
        }

        return $page->with('status', __('customer::messages.phone_verified'));
    }

    /** Link trong email xác minh (không cần đăng nhập — email + token trong link đủ). */
    public function verifyEmail(Request $request, string $token): RedirectResponse
    {
        $customer = $this->sessions->verifyEmail((string) $request->query('email', ''), $token);
        $target = LocalizedUrls::route('storefront.account.profile');

        return $customer === null
            ? redirect()->to($target)->withErrors(['business' => __('customer::messages.email_link_invalid')])
            : redirect()->to($target)->with('status', __('customer::messages.email_verified'));
    }

    public function updatePassword(PasswordRequest $request): RedirectResponse
    {
        $customer = $this->required($request);
        $data = $request->validated();
        $this->accounts->setPassword($customer->id, $data['current_password'] ?? null, $data['password'], (string) $request->session()->get(NativeCustomerSignIn::TOKEN, ''));

        return redirect()->to(LocalizedUrls::route('storefront.account.profile'))->with('status', __('storefront::messages.password_saved'));
    }

    /** Khách tải dữ liệu cá nhân của mình (bản đọc được của `GET /me/export`). */
    public function export(Request $request): BinaryFileResponse
    {
        $path = $this->accounts->personalDataFile($this->required($request)->id);

        return response()->download($path, 'du-lieu-ca-nhan-'.now(StoreClock::timezone())->format('Ymd').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->setPrivate()->deleteFileAfterSend();
    }

    public function deletion(Request $request): View
    {
        $customer = $this->required($request);

        return view('theme::pages.account.delete', [
            'customer' => $customer,
            'blockers' => $this->accounts->deletionBlockers($customer->id),
            'codeSent' => (bool) $request->session()->get('deletion_code_sent', false),
        ]);
    }

    /**
     * Gửi mã một lần xác nhận xoá tài khoản (L40) — tài khoản chưa có mật khẩu (OTP/mạng xã hội) không phải đặt mật khẩu trước.
     */
    public function sendDeletionCode(Request $request): RedirectResponse
    {
        $customer = $this->required($request);
        $sent = $this->accounts->requestDeletionCode($customer->id, (string) $request->ip());

        return back()->with('deletion_code_sent', true)->with('status', __('storefront::messages.deletion_code_sent_'.($sent['channel'] === 'email' ? 'email' : 'phone')));
    }

    /**
     * Xác nhận bằng mật khẩu hiện tại hoặc mã một lần gửi qua email/SMS.
     */
    public function destroyAccount(DeleteAccountRequest $request): RedirectResponse
    {
        $customer = $this->required($request);
        $data = $request->validated();
        $this->accounts->deleteAccount($customer->id, $data['password'] ?? null, $data['code'] ?? null);

        // Ẩn danh hoá đã thu hồi mọi token; bỏ phiên web để không còn dấu vết đăng nhập.
        NativeCustomerSignIn::forget($request);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to(LocalizedUrls::route('storefront.home'))->with('status', __('storefront::messages.account_deleted'));
    }

    public function createAddress(Request $request): View
    {
        $this->required($request);

        return $this->addressForm($request, null);
    }

    public function storeAddress(AddressRequest $request): RedirectResponse
    {
        $customer = $this->required($request);
        $this->accounts->addAddress($customer->id, $request->toAddressData());

        return redirect()->to(LocalizedUrls::route('storefront.account.addresses'))->with('status', __('storefront::messages.address_saved'));
    }

    public function editAddress(Request $request, int $address): View
    {
        $customer = $this->required($request);
        $current = $this->accounts->address($customer->id, $address) ?? abort(404);

        return $this->addressForm($request, $current);
    }

    public function updateAddress(AddressRequest $request, int $address): RedirectResponse
    {
        $customer = $this->required($request);
        $this->accounts->updateAddress($customer->id, $address, $request->toAddressData());

        return redirect()->to(LocalizedUrls::route('storefront.account.addresses'))->with('status', __('storefront::messages.address_saved'));
    }

    public function defaultAddress(Request $request, int $address): RedirectResponse
    {
        $customer = $this->required($request);
        $this->accounts->updateAddress($customer->id, $address, ['is_default' => true]);

        return redirect()->to(LocalizedUrls::route('storefront.account.addresses'))->with('status', __('storefront::messages.address_saved'));
    }

    public function destroyAddress(Request $request, int $address): RedirectResponse
    {
        $customer = $this->required($request);
        $this->accounts->deleteAddress($customer->id, $address);

        return redirect()->to(LocalizedUrls::route('storefront.account.addresses'))->with('status', __('storefront::messages.address_deleted'));
    }

    /**
     * @param  array<string, mixed>|null  $address
     */
    private function addressForm(Request $request, ?array $address): View
    {
        $country = (string) $request->old('country_code', $address['country_code'] ?? $this->shipTo->country($request));

        return view('theme::pages.account.address-form', [
            'address' => $address,
            'format' => $this->addressOptions->form($country, (string) $request->old('province_code', $address['province_code'] ?? ''), App::getLocale()),
        ]);
    }

    private function required(Request $request): CustomerData
    {
        return $this->signedIn->current($request) ?? abort(401);
    }
}
