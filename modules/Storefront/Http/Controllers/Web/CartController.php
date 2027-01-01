<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Web;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Cart\Contracts\CartLineRemover;
use Modules\Cart\Contracts\CartLineUpdater;
use Modules\Cart\Contracts\Carts;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Cart\Contracts\Data\CartView;
use Modules\Shared\Context\ReadOnlyRequest;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Application\CartPresenter;
use Modules\Storefront\Application\CartVoucher;
use Modules\Storefront\Application\CheckoutPresenter;
use Modules\Storefront\Application\NativeCart;
use Modules\Storefront\Http\Requests\CartLineRequest;
use Modules\Storefront\Http\Requests\CartQuantityRequest;
use Modules\Storefront\Http\Requests\CartSelectionRequest;
use Modules\Storefront\Http\Requests\CartVouchersRequest;

/**
 * Giỏ của native storefront. Form POST; cùng route trả JSON khi request gửi
 * `Accept: application/json` (giỏ mini offcanvas, `window.vani.cart` trong app.js của theme) — xem {@see self::payload()}.
 */
final class CartController
{
    /** Flash một lần: thay đổi giỏ gần nhất (đọc ở layout hoặc /_vani/phien). */
    public const string CHANGE_FLASH = 'vani.cart_change';

    public const string CHANGES_FLASH = 'vani.cart_changes';

    /** Ô mã: một mã giảm giá sản phẩm + một mã giảm phí giao (0.5.194). */
    private const int MAX_CODES = 2;

    /** Header JS gửi để nhận thêm HTML thân trang giỏ (`page_html`). */
    public const string VIEW_HEADER = 'X-Vani-Cart-View';

    public function __construct(
        private readonly Carts $carts,
        private readonly CartLineRemover $lineRemover,
        private readonly CartLineUpdater $lineUpdater,
        private readonly NativeCart $cart,
        private readonly CartPresenter $presenter,
        private readonly CartVoucher $voucher,
        private readonly CheckoutPresenter $checkout,
        private readonly ReadOnlyRequest $readOnly,
    ) {}

    public function show(Request $request): View|JsonResponse
    {
        if ($request->expectsJson()) {
            return $this->payload();
        }
        $view = $this->cart->current();
        ['cart' => $cart, 'summary' => $summary, 'voucher' => $voucher] = $this->viewed($view, $view === null ? null : $this->cart->key());

        return view('theme::pages.cart', [
            'cart' => $cart,
            'voucher' => $voucher,
            'discountSummary' => $summary,
        ]);
    }

    public function add(CartLineRequest $request): RedirectResponse|JsonResponse
    {
        if (($items = $request->items()) !== null) {
            return $this->addMany($items, $request->expectsJson());
        }
        $quantity = $request->quantity();
        $buyNow = $request->boolean('buy_now');
        $key = $this->cart->keyOrCreate();
        $view = $buyNow
            ? $this->carts->buyNow($key, $request->variantId(), $quantity, $request->lineOptions())
            : $this->carts->addLine($key, $request->variantId(), $quantity, $request->lineOptions());
        $line = collect($view->lines)->firstWhere('variantId', $request->variantId());
        $change = $line === null ? null : $this->presenter->change('add', $line, $quantity);

        // Mua ngay (§3.8): chỉ dòng vừa thêm được chọn, đi thẳng tới checkout; các dòng khác ở lại giỏ.
        if ($request->expectsJson()) {
            return $this->payload($change, __('storefront::messages.added_to_cart'), $buyNow ? LocalizedUrls::route('storefront.checkout') : null, cartView: $view, cartKey: $key);
        }
        $redirect = $buyNow
            ? redirect()->to(LocalizedUrls::route('storefront.checkout'))
            : redirect()->to(LocalizedUrls::route('storefront.cart'))->with('status', __('storefront::messages.added_to_cart'));

        return $redirect->with(self::CHANGE_FLASH, $change);
    }

    /**
     * Thêm nhiều món một lần (vd. cả bộ combo): một món lỗi thì giỏ giữ nguyên, khách nhận thông báo lỗi của món đó.
     *
     * @param  list<array{variant_id: int, quantity: int}>  $items
     */
    private function addMany(array $items, bool $json): RedirectResponse|JsonResponse
    {
        $key = $this->cart->keyOrCreate();
        $view = $this->carts->addLines($key, $items);
        $quantities = [];
        foreach ($items as $item) {
            $id = $item['variant_id'];
            $quantities[$id] = ($quantities[$id] ?? 0) + $item['quantity'];
        }
        $lines = collect($view->lines)->keyBy('variantId');
        $changes = [];
        foreach ($quantities as $variantId => $quantity) {
            $line = $lines->get($variantId);
            if ($line !== null) {
                $changes[] = $this->presenter->change('add', $line, $quantity);
            }
        }
        $change = $changes[0] ?? null;
        if ($json) {
            return $this->payload($change, __('storefront::messages.added_items_to_cart', ['count' => count($items)]), changes: $changes, cartView: $view, cartKey: $key);
        }

        return redirect()->to(LocalizedUrls::route('storefront.cart'))
            ->with('status', __('storefront::messages.added_items_to_cart', ['count' => count($items)]))
            ->with(self::CHANGE_FLASH, $change)->with(self::CHANGES_FLASH, $changes);
    }

    /**
     * Chọn dòng để thanh toán: `lines[]` là các dòng đã đánh dấu.
     */
    public function select(CartSelectionRequest $request): RedirectResponse|JsonResponse
    {
        $key = $this->cart->key();
        abort_if($key === null, 404);

        $view = match ($request->mode()) {
            'select' => $this->carts->select($key, $request->lineIds()),
            'deselect' => $this->carts->deselect($key, $request->lineIds()),
            default => $this->carts->selectOnly($key, $request->lineIds()),
        };
        // `checkout=1` (0.3.95): nút "Thanh toán" khi giỏ chưa sẵn sàng — chọn các dòng mua được rồi sang checkout ngay.
        $next = $request->boolean('checkout') && $view->isCheckoutReady() ? LocalizedUrls::route('storefront.checkout') : null;

        if ($request->expectsJson()) {
            return $this->payload(null, null, $next, cartView: $view, cartKey: $key);
        }

        return redirect()->to($next ?? LocalizedUrls::route('storefront.cart'));
    }

    public function update(CartQuantityRequest $request, int $line): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $key = $this->cart->key();
        abort_if($key === null, 404);

        $update = $this->lineUpdater->updateLineWithDetails($key, $line, (int) $data['quantity']);
        $delta = (int) $data['quantity'] - $update->previousQuantity;
        $change = $delta === 0 ? null : $this->presenter->change($delta > 0 ? 'add' : 'remove', $update->line, abs($delta));

        return $request->expectsJson()
            ? $this->payload($change, __('storefront::messages.cart_updated'), cartView: $update->cart, cartKey: $key)
            : redirect()->to(LocalizedUrls::route('storefront.cart'))->with(self::CHANGE_FLASH, $change);
    }

    public function remove(Request $request, int $line): RedirectResponse|JsonResponse
    {
        $key = $this->cart->key();
        abort_if($key === null, 404);

        $removal = $this->lineRemover->removeLineWithDetails($key, $line);
        $change = $this->presenter->change('remove', $removal->removedLine, $removal->removedLine->quantity);

        return $request->expectsJson()
            ? $this->payload($change, __('storefront::messages.cart_line_removed'), cartView: $removal->cart, cartKey: $key)
            : redirect()->to(LocalizedUrls::route('storefront.cart'))->with(self::CHANGE_FLASH, $change);
    }

    /**
     * Áp mã giảm giá cho giỏ (lưu trên giỏ, dùng chung với Storefront API — ADR-044); `code` rỗng = bỏ mã.
     */
    /**
     * Ô mã của giỏ (0.5.194): `code` thêm mã (cùng loại với mã đang gắn → từ chối), `replace` + `code` đổi mã, `remove` bỏ một
     * mã, `code` rỗng = bỏ hết.
     */
    public function voucher(CartVouchersRequest $request): RedirectResponse|JsonResponse
    {
        // Chỉ đổi danh sách mã của giỏ, không đổi giá hay tồn: lượt tính thử mã và phần dựng phản hồi dùng chung dữ liệu đã đọc.
        // Lần ghi vẫn khoá và đọc giỏ mới; lúc đặt hàng mã được kiểm lại.
        return $this->readOnly->run(fn (): RedirectResponse|JsonResponse => $this->changeVouchers($request));
    }

    private function changeVouchers(CartVouchersRequest $request): RedirectResponse|JsonResponse
    {
        $code = $request->codes()[0] ?? '';
        $key = $this->cart->current() === null ? null : $this->cart->key();

        if ($key !== null && ($removing = $request->removing()) !== null) {
            $this->voucher->remove($key, $removing);
            $message = __('storefront::messages.voucher_code_removed', ['code' => $removing]);
        } elseif ($code === '' || $key === null) {
            if ($key !== null) {
                $this->voucher->forget($key);
            }
            $message = __('storefront::messages.voucher_removed');
        } else {
            $replacing = $request->replacing();
            $rejection = $this->voucher->add($key, $code, $replacing);
            if ($rejection !== null) {
                throw ValidationException::withMessages(['code' => $rejection]);
            }
            $message = CartVoucher::appliedMessage($code, $replacing);
        }

        return $request->expectsJson()
            ? $this->payload(null, $message)
            : redirect()->to(LocalizedUrls::route('storefront.cart'))->with('status', $message);
    }

    /**
     * Giỏ đã trình bày kèm `promotion_hints`, `shipping_discount` (0.5.193 — nguồn thanh tiến độ freeship trong slot
     * `cart.after_lines`) và tóm tắt giảm giá.
     *
     * @return array{cart: array<string, mixed>|null, summary: array<string, mixed>|null, voucher: array<string, mixed>|null}
     */
    private function viewed(?CartView $view, ?CartKey $key): array
    {
        if ($view === null || $key === null) {
            return ['cart' => $view === null ? null : $this->presenter->present($view), 'summary' => null, 'voucher' => null];
        }
        ['cart' => $view, 'summary' => $summary, 'totals' => $totals] = $this->voucher->withSummary($key, $view);

        return [
            'cart' => $this->presenter->present($view, $this->checkout->promotionProgress($totals?->promotions, $view->currencyCode)),
            'summary' => $summary,
            'voucher' => self::voucherBox($summary, $this->voucher->attached($view->voucherCodes, $totals)),
        ];
    }

    /**
     * Trạng thái giỏ cho JS: `cart` (như Storefront API), `count` (số món, cho nhãn ở header), `voucher` (mã đang giữ + mức
     * giảm), `html` (giỏ mini render bằng partial `theme::partials.mini-cart` — theme con override được), `change` (cho sự
     * kiện `vani:cart-updated`), `message`, `redirect` (Mua ngay → checkout). Trang giỏ gửi `X-Vani-Cart-View: page` (0.3.94)
     * → thêm `page_html` (partial `theme::partials.cart-page`). Thêm nhiều SKU trả đủ từng dòng trong `changes`.
     *
     * @param  array<string, mixed>|null  $change
     * @param  list<array<string, mixed>>  $changes
     */
    private function payload(
        ?array $change = null,
        ?string $message = null,
        ?string $redirect = null,
        array $changes = [],
        ?CartView $cartView = null,
        ?CartKey $cartKey = null,
    ): JsonResponse {
        // Giỏ đã ghi xong: phần dựng phản hồi chỉ đọc, như GET trang giỏ — khuyến mãi, mã và thành phần set tra một lần.
        return $this->readOnly->run(fn (): JsonResponse => $this->render($change, $message, $redirect, $changes, $cartView, $cartKey), afterWrite: true);
    }

    /**
     * @param  array<string, mixed>|null  $change
     * @param  list<array<string, mixed>>  $changes
     */
    private function render(?array $change, ?string $message, ?string $redirect, array $changes, ?CartView $cartView, ?CartKey $cartKey): JsonResponse
    {
        if ($cartView === null) {
            $cartView = $this->cart->current();
            $cartKey = $cartView === null ? null : $this->cart->key();
        }
        ['cart' => $cart, 'summary' => $summary, 'voucher' => $voucher] = $this->viewed($cartView, $cartKey);
        $data = ['cart' => $cart, 'voucher' => $voucher, 'discountSummary' => $summary];

        return response()->json([
            'cart' => $cart,
            'count' => $cartView->itemCount ?? 0,
            'voucher' => $voucher,
            'html' => view('theme::partials.mini-cart', $data)->render(),
            'page_html' => request()->header(self::VIEW_HEADER) === 'page' ? view('theme::partials.cart-page', $data)->render() : null,
            'change' => $change,
            'changes' => $changes,
            'message' => $message,
            'redirect' => $redirect,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Ô mã của theme (`$voucher`): tóm tắt khi giỏ có mã; giữ khoá `rejection` (luôn null — mã hỏng đã bị bỏ) cho theme cũ.
     *
     * @param  array{code: ?string, discount: array<string, mixed>, total: array<string, mixed>}|null  $summary
     * @param  list<array{code: string, discount: array<string, mixed>}>  $codes  mã đang gắn (0.5.194: tối đa một mã mỗi loại)
     * @return array{code: string, codes: list<array{code: string, discount: array<string, mixed>}>, can_add: bool, discount: array<string, mixed>, total: array<string, mixed>, rejection: null}|null
     */
    private static function voucherBox(?array $summary, array $codes): ?array
    {
        return isset($summary['code']) && $codes !== []
            ? [...$summary, 'codes' => $codes, 'can_add' => count($codes) < self::MAX_CODES, 'rejection' => null]
            : null;
    }
}
