<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Web;

use Illuminate\Contracts\Session\Session;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Checkout\Contracts\Checkout;
use Modules\Checkout\Contracts\CheckoutRejected;
use Modules\Checkout\Contracts\Data\Totals;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Payment\Contracts\Data\PaymentInitiation;
use Modules\Shared\Context\ReadOnlyRequest;
use Modules\Shared\Http\Middleware\ResolveStorefrontContext;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Application\AddressOptions;
use Modules\Storefront\Application\CartVoucher;
use Modules\Storefront\Application\CheckoutPresenter;
use Modules\Storefront\Application\NativeCart;
use Modules\Storefront\Application\PaymentPresenter;
use Modules\Storefront\Http\Requests\CheckoutRequestForm;
use Modules\Storefront\View\CheckoutForm;

/**
 * Checkout của native storefront: một form, đặt hàng bằng POST thường (Idempotency-Key là trường ẩn sinh khi
 * render form, `expected_total` là tổng khách đang thấy — ADR-023). Nút "Áp dụng" tính lại mà không đặt hàng.
 */
final class CheckoutController
{
    public function __construct(
        private readonly Checkout $checkout,
        private readonly NativeCart $cart,
        private readonly CheckoutPresenter $presenter,
        private readonly AddressOptions $addresses,
        private readonly CartVoucher $voucher,
        private readonly CheckoutForm $form,
        private readonly ReadOnlyRequest $readOnly,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $key = $this->cart->current() === null ? null : $this->cart->key();
        if ($key === null) {
            return redirect()->to(LocalizedUrls::route('storefront.cart'));
        }

        $old = (array) $request->old();
        // Mã của giỏ (ADR-044): mã khách vừa gõ đã được thêm vào giỏ khi gửi form (store); bị từ chối thì một dòng nhắc kèm lý do
        // (flash `voucher_notice`). Mã đã gắn mà báo giá không nhận **không** tự bỏ (0.5.194): ô mã hiện lý do, khách tự bỏ.
        $customer = $request->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE);
        $errors = $request->session()->get('errors');
        $form = $this->form->for($old, $customer === null ? null : (int) $customer->id, $errors instanceof ViewErrorBag ? $errors->getBag('default') : null);
        // Báo giá theo đúng giá trị đang hiện trên form (cả địa chỉ điền sẵn): phí giao của hãng có thể theo địa chỉ.
        $checkoutQuote = $this->checkout->quote(CheckoutRequestForm::build(Arr::undot($form['values']), $key, (string) $request->attributes->get(ResolveStorefrontContext::SOURCE_ATTRIBUTE, 'web')));
        $quote = $this->presenter->quote($checkoutQuote);
        $voucherNotice = $request->session()->get('voucher_notice');
        $vouchers = $this->voucherBox($key, $checkoutQuote->totals, $quote['rejected_vouchers']);
        $quote['rejected_vouchers'] = [];

        $directory = $this->addresses->directory();
        $province = $form['values']['shipping_address.province_code'] ?? '';

        return view('theme::pages.checkout', [
            'quote' => $quote,
            // Giá trị từng ô (lần gửi trước, hoặc điền sẵn từ tài khoản), sổ địa chỉ, tóm tắt lỗi — CheckoutForm.
            'form' => $form,
            'vouchers' => $vouchers,
            'voucherNotice' => $voucherNotice,
            'idempotencyKey' => (string) Str::ulid(),
            // Có danh mục địa giới (plugin): chọn tỉnh/phường; không có: nhập tự do.
            'provinces' => $directory?->provinces(),
            'wards' => $directory === null || $province === '' ? [] : $directory->wards($province),
        ]);
    }

    public function store(CheckoutRequestForm $request, Session $session, PaymentPresenter $payments): RedirectResponse|Response
    {
        // Cùng hợp đồng đầu vào với Storefront API (ADR-044): luật validate và cách dựng CheckoutRequest ở CheckoutRequestForm.
        $data = $request->validated();

        $view = $request->header('X-Vani-Checkout-View');
        if ($view === 'quote' && $request->input('action') === 'quote') {
            // Tính lại báo giá khi khách đổi địa chỉ/phương thức (gọi nhiều lần): chỉ đọc — giỏ, khuyến mãi, voucher tra một lần (§6b L94).
            // Mã đang gõ trong ô không được áp ở đây (chỉ "Áp dụng" mới áp).
            return $this->readOnly->run(fn (): RedirectResponse|Response => $this->quoteView($request, $data));
        }
        if ($view === 'voucher' && ($request->input('action') === 'quote' || filled($data['voucher_remove'] ?? null))) {
            // "Áp dụng" / "Bỏ mã" trong popup mã khi có JS: đổi mã của giỏ như form thường rồi trả HTML rút gọn như báo giá
            // (thay vùng tóm tắt, không tải lại trang). Mã bị từ chối → dòng nhắc `voucher_notice` trong vùng tóm tắt; đổi được
            // mã → câu báo cho toast.
            if (! $this->cart->exists()) {
                return redirect()->to(LocalizedUrls::route('storefront.checkout'))->withInput();
            }

            return $this->quoteView($request, $data, $this->changeVouchers($this->cart->key(), $data));
        }

        // Đặt hàng dựng giỏ trong khoá (`lockForCheckout`): ở đây chỉ cần biết còn giỏ, không dựng giỏ (§6b L95).
        if (! $this->cart->exists()) {
            return redirect()->to(LocalizedUrls::route('storefront.checkout'))->withInput();
        }

        // Ô mã ghi vào giỏ như ô mã ở trang giỏ (một mô hình, ADR-044; 0.5.194: thêm mã, tối đa một mã mỗi loại). "Bỏ mã" bỏ một
        // mã rồi tính lại. Mã gõ vào không dùng được thì không gắn (như `PUT /vouchers`): "Áp dụng" → nhắc kèm lý do; "Đặt hàng"
        // → đơn đặt không kèm mã đó. Mã **đã gắn** mà không còn dùng được → Checkout từ chối đặt (`checkout.voucher_rejected`).
        $key = $this->cart->key();
        if (filled($data['voucher_remove'] ?? null)) {
            return redirect()->to(LocalizedUrls::route('storefront.checkout'))->withInput($request->except('voucher_code', 'voucher_remove'))
                ->with('status', $this->changeVouchers($key, $data)['message']);
        }
        $change = $this->changeVouchers($key, $data);
        if ($request->input('action') === 'quote') {
            return redirect()->to(LocalizedUrls::route('storefront.checkout'))->withInput($request->except('voucher_code', 'voucher_replace'))
                ->with(['voucher_notice' => $change['notice'], 'status' => $change['message']]);
        }

        try {
            $result = $this->checkout->placeOrder($request->toCheckoutRequest($this->cart->key()), (string) $data['idempotency_key']);
        } catch (CheckoutRejected $exception) {
            return redirect()->to(LocalizedUrls::route('storefront.checkout'))->withInput()->withErrors($this->errors($exception));
        }

        $order = $result->body;
        $session->put("vani.orders.{$order['id']}", [
            'token' => $order['access_token'],
            'payment' => $result->payment === null ? null : $payments->present($result->payment),
        ]);
        // Không quên giỏ trong phiên: dòng chưa chọn còn ở lại (§3.8); giỏ đã đóng thì NativeCart::current() tự bỏ.

        // Cổng chuyển hướng (VNPay…): sang trang cổng ngay; khách quay về qua return URL của cổng → trang đơn.
        $action = $result->payment?->action;
        if ($action !== null && $action->type === PaymentInitiation::REDIRECT && $action->url !== null) {
            return redirect()->away($action->url);
        }

        return redirect()->to(LocalizedUrls::route('storefront.order', $order['id']));
    }

    /**
     * Đổi mã của giỏ theo form: `voucher_remove` bỏ một mã; không thì thêm `voucher_code` (kèm `voucher_replace` — mã đang gắn
     * khách chủ động đổi). `notice`: lời nhắc khi mã gõ vào không dùng được (không gắn); `message`: câu báo đã áp / đổi / bỏ mã
     * (toast). Ô mã trống: cả hai null.
     *
     * @param  array<string, mixed>  $data
     * @return array{notice: ?string, message: ?string}
     */
    private function changeVouchers(CartKey $key, array $data): array
    {
        $removing = trim((string) ($data['voucher_remove'] ?? ''));
        if ($removing !== '') {
            $this->voucher->remove($key, $removing);

            return ['notice' => null, 'message' => __('storefront::messages.voucher_code_removed', ['code' => $removing])];
        }
        $typed = trim((string) ($data['voucher_code'] ?? ''));
        if ($typed === '') {
            return ['notice' => null, 'message' => null];
        }
        $replacing = trim((string) ($data['voucher_replace'] ?? '')) ?: null;
        $notice = $this->voucher->add($key, $typed, $replacing);

        return ['notice' => $notice, 'message' => $notice === null ? CartVoucher::appliedMessage($typed, $replacing) : null];
    }

    /**
     * HTML rút gọn của checkout sau khi tính lại (partial `checkout-quote`): vùng tóm tắt, giao hàng, thanh toán, thanh đáy.
     *
     * @param  array<string, mixed>  $data
     * @param  array{notice: ?string, message: ?string}  $voucherChange
     */
    private function quoteView(CheckoutRequestForm $request, array $data, array $voucherChange = ['notice' => null, 'message' => null]): RedirectResponse|Response
    {
        if ($this->cart->current() === null) {
            return redirect()->to(LocalizedUrls::route('storefront.checkout'))->withInput();
        }
        $key = $this->cart->key();
        $checkoutQuote = $this->checkout->quote($request->toCheckoutRequest($key));
        $quote = $this->presenter->quote($checkoutQuote);
        $vouchers = $this->voucherBox($key, $checkoutQuote->totals, $quote['rejected_vouchers']);
        $quote['rejected_vouchers'] = [];
        // Mã áp được cho giỏ nhưng báo giá hiện tại (địa chỉ, phương thức giao) không nhận: lý do hiện tại chỗ, không báo thành công.
        $typed = trim((string) ($data['voucher_code'] ?? ''));
        $applied = array_all($vouchers['codes'], fn (array $attached): bool => $attached['message'] === null || strcasecmp($attached['code'], $typed) !== 0);

        return response()->view('theme::partials.checkout-quote', [
            'quote' => $quote,
            'values' => Arr::dot($data),
            'vouchers' => $vouchers,
            'voucherNotice' => $voucherChange['notice'],
            'voucherMessage' => $applied ? $voucherChange['message'] : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Ô mã của checkout: mã đang gắn kèm phần giảm, và lý do với mã đang gắn mà báo giá hiện tại (địa chỉ, phương thức giao)
     * không nhận — khách bỏ mã trước khi đặt (đặt hàng sẽ bị từ chối `checkout.voucher_rejected`, 0.5.194).
     *
     * @param  list<array{code: string, reason: string, message: string}>  $rejections
     * @return array{codes: list<array{code: string, discount: array<string, mixed>, message: ?string}>, can_add: bool}
     */
    private function voucherBox(CartKey $key, Totals $totals, array $rejections): array
    {
        $messages = array_column($rejections, 'message', 'code');
        $codes = array_map(fn (array $attached): array => [...$attached, 'message' => $messages[$attached['code']] ?? null],
            $this->voucher->attached($this->voucher->codes($key), $totals));

        return ['codes' => $codes, 'can_add' => count($codes) < 2];
    }

    /**
     * Lỗi checkout → lỗi theo trường của form (trường không xác định → `business`).
     *
     * @return array<string, string>
     */
    private function errors(CheckoutRejected $exception): array
    {
        if ($exception->errorCode() === 'checkout.voucher_rejected') {
            // Mã của giỏ không còn dùng được (0.5.194): lý do từng mã ở ô mã giảm giá.
            return ['voucher_code' => implode(' ', array_map(
                fn (array $voucher): string => $voucher['hint'] ?? CartVoucher::message((string) $voucher['reason'], (string) $voucher['code']),
                (array) ($exception->details()['vouchers'] ?? []),
            ))];
        }
        $errors = [];
        foreach ((array) ($exception->details()['issues'] ?? []) as $issue) {
            $field = $issue['field'] ?? null;
            $field = match (true) {
                $field === null => 'business',
                str_starts_with($field, 'shipping_address.province') => $this->addresses->directory() !== null ? 'shipping_address.province_code' : 'shipping_address.province_name',
                str_starts_with($field, 'shipping_address.ward') => $this->addresses->directory() !== null ? 'shipping_address.ward_code' : 'shipping_address.ward_name',
                default => $field,
            };
            $errors[$field] ??= (string) $issue['message'];
        }

        return $errors === [] ? ['business' => $exception->getMessage()] : $errors;
    }
}
