<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Checkout\Contracts\Checkout;
use Modules\Shared\Context\ReadOnlyRequest;
use Modules\Storefront\Application\CheckoutPresenter;
use Modules\Storefront\Http\Requests\CheckoutRequestForm;

/**
 * Checkout không lưu phiên: client gửi đủ dữ liệu mỗi lần. Đặt hàng bắt buộc Idempotency-Key (ADR-014)
 * và expected_total (tổng khách đã thấy khi quote).
 */
final class CheckoutController
{
    public const string IDEMPOTENCY_HEADER = 'Idempotency-Key';

    public function quote(CheckoutRequestForm $request, string $cart, Checkout $checkout, CheckoutPresenter $presenter, ReadOnlyRequest $readOnly): JsonResponse
    {
        // POST nhưng không ghi dữ liệu nghiệp vụ: đọc một lần trong phạm vi chỉ đọc, như nút "Áp dụng" của trang thanh toán.
        return $readOnly->run(fn (): JsonResponse => response()->json(['data' => $presenter->quote($checkout->quote($request->toCheckoutRequest($this->key($request, $cart))))]));
    }

    public function placeOrder(CheckoutRequestForm $request, string $cart, Checkout $checkout, CheckoutPresenter $presenter): JsonResponse
    {
        $key = (string) $request->headers->get(self::IDEMPOTENCY_HEADER, '');
        abort_if(preg_match('/^[A-Za-z0-9_-]{8,128}$/', $key) !== 1, 400, __('checkout::messages.idempotency_key_required'));

        $result = $checkout->placeOrder($request->toCheckoutRequest($this->key($request, $cart)), $key);

        // Mã của giỏ không còn dùng được → `checkout.voucher_rejected` (0.5.194), không có mã bị bỏ để báo.
        return response()->json(['data' => $presenter->placed($result)], $result->status, $result->replayed ? ['Idempotent-Replayed' => 'true'] : []);
    }

    private function key(CheckoutRequestForm $request, string $cart): CartKey
    {
        return new CartKey($cart, (string) $request->headers->get(CartController::TOKEN_HEADER, ''));
    }
}
