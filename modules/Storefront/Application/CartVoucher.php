<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Cart\Contracts\Carts;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Cart\Contracts\Data\CartView;
use Modules\Checkout\Contracts\Checkout;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Contracts\Data\Totals;
use Modules\Promotion\Contracts\Data\VoucherRejection;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;

/**
 * Mã giảm giá của giỏ — một mô hình cho mọi kênh (ADR-044 §5): mã lưu trên giỏ (`Carts::setVoucherCodes`), Storefront API
 * `PUT /carts/{id}/vouchers` và ô mã của Blade cùng đi qua đây. Chỉ lưu mã đang dùng được; mã bị từ chối trả lý do. Mỗi giỏ tối
 * đa một mã mỗi loại (giảm giá sản phẩm, giảm phí giao — 0.5.194, luật ở engine khuyến mãi). Checkout tính trên mã của giỏ;
 * mã hỏng lúc đặt hàng bị từ chối (`checkout.voucher_rejected`). Xem trước mức giảm bằng báo giá checkout của các dòng đã chọn —
 * chưa có địa chỉ nên chưa tính phí giao.
 */
final class CartVoucher
{
    public function __construct(
        private readonly Carts $carts,
        private readonly Checkout $checkout,
        private readonly MoneyFormatter $money,
    ) {}

    /**
     * Mã đang gắn với giỏ (tối đa một mã mỗi loại — 0.5.194).
     *
     * @return list<string>
     */
    public function codes(CartKey $cart): array
    {
        return $this->carts->voucherCodes($cart);
    }

    /**
     * Mã đang gắn kèm phần giảm của từng mã theo báo giá (giảm tiền hàng + giảm phí giao) — ô mã của Blade.
     *
     * @param  list<string>  $codes
     * @return list<array{code: string, discount: array<string, mixed>}>
     */
    public function attached(array $codes, ?Totals $totals): array
    {
        return array_map(function (string $code) use ($totals): array {
            $amount = 0;
            foreach ($totals->promotions->applied ?? [] as $applied) {
                if ($applied->voucherCode !== null && strcasecmp($applied->voucherCode, $code) === 0) {
                    $amount += $applied->total->amount;
                }
            }

            return ['code' => $code, 'discount' => $this->money->toArray(Money::of($amount, $totals->currencyCode ?? (string) config('vanishop.currency')))];
        }, $codes);
    }

    /** Bỏ mã của giỏ; giỏ không có mã thì không ghi (đặt hàng với ô mã trống không dựng lại giỏ, §6b L95). */
    public function forget(CartKey $cart): void
    {
        if ($this->carts->voucherCodes($cart) !== []) {
            $this->carts->setVoucherCodes($cart, []);
        }
    }

    /**
     * Đặt danh sách mã của giỏ: tính thử với đúng các mã này, chỉ lưu mã dùng được.
     *
     * @param  list<string>  $codes
     * @return array{cart: CartView, rejected: list<VoucherRejection>}
     */
    public function applyCodes(CartKey $cart, array $codes): array
    {
        $codes = array_values(array_filter(array_map(fn (mixed $code): string => trim((string) $code), $codes), fn (string $code): bool => $code !== ''));
        $rejected = $codes === [] ? [] : $this->totals($cart, $codes)->rejectedVouchers;
        $accepted = array_values(array_filter($codes, fn (string $code): bool => self::find($rejected, $code) === null));

        return ['cart' => $this->carts->setVoucherCodes($cart, $accepted), 'rejected' => $rejected];
    }

    /**
     * Ô mã của Blade: **thêm** một mã vào giỏ (0.5.194) — mã cùng loại với mã đang gắn bị từ chối (`duplicate_type`), không tự
     * thay. `$replace`: mã đang gắn mà khách chủ động đổi sang `$code` (nút "Đổi sang mã này"). Mã mới bị từ chối thì giỏ giữ
     * nguyên. Trả lý do từ chối (null = đã áp dụng).
     */
    public function add(CartKey $cart, string $code, ?string $replace = null): ?string
    {
        $code = trim($code);
        $current = $this->carts->voucherCodes($cart);
        if ($replace === null && array_any($current, fn (string $attached): bool => strcasecmp($attached, $code) === 0)) {
            return null;
        }
        $kept = array_values(array_filter($current, fn (string $attached): bool => strcasecmp($attached, $code) !== 0
            && ($replace === null || strcasecmp($attached, $replace) !== 0)));
        $codes = [...$kept, $code];
        $rejected = $this->totals($cart, $codes)->rejectedVouchers;
        $rejection = self::find($rejected, $code);
        if ($rejection !== null) {
            return self::describe($rejection);
        }
        $this->carts->setVoucherCodes($cart, array_values(array_filter($codes, fn (string $kept): bool => self::find($rejected, $kept) === null)));

        return null;
    }

    /** Câu báo đã áp mã (`add()` trả null): "Đã áp dụng mã…" hoặc "Đã đổi mã… sang…" khi có mã bị thay. */
    public static function appliedMessage(string $code, ?string $replaced = null): string
    {
        return $replaced === null
            ? __('storefront::messages.voucher_applied', ['code' => $code])
            : __('storefront::messages.voucher_switched', ['code' => $code, 'from' => $replaced]);
    }

    /** Bỏ một mã của giỏ (Blade). */
    public function remove(CartKey $cart, string $code): void
    {
        $current = $this->carts->voucherCodes($cart);
        $kept = array_values(array_filter($current, fn (string $attached): bool => strcasecmp($attached, trim($code)) !== 0));
        if ($kept !== $current) {
            $this->carts->setVoucherCodes($cart, $kept);
        }
    }

    /**
     * Tóm tắt giảm giá của trang giỏ — một nguồn cho Blade (`discountSummary`) và Storefront API (`discount_summary` của
     * `GET /carts/{id}`, `/me/cart`, 0.5.166): mã đang gắn (null = chỉ giảm tự động), mức giảm, tạm tính sau giảm.
     * Giỏ trống hoặc không có giảm → null. Như `preview`, mã không còn dùng được bị bỏ khỏi giỏ.
     *
     * @return array{code: ?string, discount: array<string, mixed>, total: array<string, mixed>}|null
     */
    public function summary(CartKey $cart, CartView $view): ?array
    {
        return $this->summaryWithTotals($cart, $view)['summary'];
    }

    /**
     * Giỏ kèm tóm tắt giảm giá cho `GET /carts/{id}`, `/me/cart`: tóm tắt có thể bỏ mã hỏng khỏi giỏ → đọc lại giỏ để
     * `voucher_codes` khớp `discount_summary.code`. `totals`: báo giá của giỏ (null khi giỏ trống) — nguồn của
     * `promotion_hints` (0.5.193).
     *
     * @return array{cart: CartView, summary: array{code: ?string, discount: array<string, mixed>, total: array<string, mixed>}|null, totals: ?Totals}
     */
    public function withSummary(CartKey $cart, CartView $view): array
    {
        ['summary' => $summary, 'totals' => $totals] = $this->summaryWithTotals($cart, $view);
        if ($view->voucherCodes !== [] && $view->voucherCodes !== $this->carts->voucherCodes($cart)) {
            $view = $this->carts->view($cart);
        }

        return ['cart' => $view, 'summary' => $summary, 'totals' => $totals];
    }

    /**
     * Mã đầu tiên đang gắn với giỏ và mức giảm hiện tại. Mã không còn dùng được thì tự bỏ khỏi giỏ.
     * Khi trang giỏ yêu cầu, trả thêm mức giảm tự động với `code` là null.
     *
     * @return array{code: ?string, discount: array<string, mixed>, total: array<string, mixed>, rejection: null}|null
     */
    public function preview(CartKey $cart, bool $includeAutomatic = false, ?CartView $view = null): ?array
    {
        return $this->evaluate($cart, $includeAutomatic, $view)['preview'];
    }

    /**
     * @return array{summary: array{code: ?string, discount: array<string, mixed>, total: array<string, mixed>}|null, totals: ?Totals}
     */
    private function summaryWithTotals(CartKey $cart, CartView $view): array
    {
        if ($view->lines === []) {
            return ['summary' => null, 'totals' => null];
        }
        ['preview' => $preview, 'totals' => $totals] = $this->evaluate($cart, true, $view);

        return ['summary' => $preview === null ? null : ['code' => $preview['code'], 'discount' => $preview['discount'], 'total' => $preview['total']], 'totals' => $totals];
    }

    /**
     * @return array{preview: array{code: ?string, discount: array<string, mixed>, total: array<string, mixed>, rejection: null}|null, totals: ?Totals}
     */
    private function evaluate(CartKey $cart, bool $includeAutomatic, ?CartView $view): array
    {
        $codes = ($view ?? $this->carts->view($cart))->voucherCodes;
        if ($codes === [] && ! $includeAutomatic) {
            return ['preview' => null, 'totals' => null];
        }
        $totals = $this->totals($cart, null);
        if ($totals->rejectedVouchers !== []) {
            $codes = array_values(array_filter($codes, fn (string $code): bool => self::find($totals->rejectedVouchers, $code) === null));
            $this->carts->setVoucherCodes($cart, $codes);
        }
        if ($codes === [] && (! $includeAutomatic || $totals->discount->isZero())) {
            return ['preview' => null, 'totals' => $totals];
        }

        return ['preview' => [
            'code' => $codes[0] ?? null,
            'discount' => $this->money->toArray($totals->discount),
            // Tạm tính sau giảm, chưa gồm phí giao.
            'total' => $this->money->toArray($totals->subtotal->subtract($totals->discount)),
            'rejection' => null,
        ], 'totals' => $totals];
    }

    /**
     * Lý do từ chối mã trong một báo giá checkout (null = áp dụng được / không có mã đó).
     *
     * @param  list<VoucherRejection>  $rejections
     */
    public static function rejectionFor(array $rejections, string $code): ?string
    {
        $rejection = self::find($rejections, $code);

        return $rejection === null ? null : self::describe($rejection);
    }

    /**
     * Câu cho khách: gợi ý của rule nếu có ("Mua thêm 120.000đ để dùng mã", 0.5.109), không thì theo lý do.
     */
    public static function describe(VoucherRejection $rejection): string
    {
        return $rejection->hint ?? self::message($rejection->reason, $rejection->code);
    }

    /**
     * Câu cho khách theo lý do từ chối (`VoucherRejection::$reason`); lý do lạ → "không áp dụng được".
     */
    public static function message(string $reason, string $code): string
    {
        $key = "storefront::messages.voucher_rejections.{$reason}";

        return trans()->has($key) ? __($key, ['code' => $code]) : __('storefront::messages.voucher_rejections.not_applicable', ['code' => $code]);
    }

    /**
     * @param  list<VoucherRejection>  $rejections
     */
    private static function find(array $rejections, string $code): ?VoucherRejection
    {
        foreach ($rejections as $rejection) {
            if (strcasecmp($rejection->code, $code) === 0) {
                return $rejection;
            }
        }

        return null;
    }

    /**
     * @param  list<string>|null  $codes  null = mã đang lưu trên giỏ
     */
    private function totals(CartKey $cart, ?array $codes): Totals
    {
        return $this->checkout->quote(new CheckoutRequest(
            cart: $cart, contact: null, shippingAddress: null, shippingMethod: null, paymentMethod: null,
            voucherCodes: $codes, note: null, expectedTotal: null,
        ))->totals;
    }
}
