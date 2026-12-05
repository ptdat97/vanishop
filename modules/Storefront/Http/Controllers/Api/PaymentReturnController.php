<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Payment\Contracts\Data\GatewayPaymentStatus;
use Modules\Payment\Contracts\Payments;
use Modules\Shared\Support\LocalizedUrls;

/**
 * Return URL của cổng thanh toán khi có storefront ngoài (0.5.164, G1): trình duyệt khách quay về đây (host VaniShop), cổng
 * đọc tham số trả về (`HandlesReturn`), rồi 302 về trang đơn của storefront (`storefront.order`, theo VANI_STOREFRONT_URL)
 * kèm `?thanh-toan=paid|pending|failed`; không xác định được giao dịch → trang chủ `?thanh-toan=unknown`. Không ghi nhận
 * thanh toán — chỉ callback/IPN đã xác minh mới ghi; storefront đọc trạng thái qua GET /orders/{order}.
 */
final class PaymentReturnController
{
    public const string QUERY = 'thanh-toan';

    public function __invoke(string $gateway, Request $request, Payments $payments): RedirectResponse
    {
        $result = $payments->resolveReturn($gateway, $request);
        $payment = $result?->paymentPublicId === null ? null : $payments->view($result->paymentPublicId);
        if ($payment === null) {
            return $this->redirect(LocalizedUrls::route('storefront.home', [self::QUERY => 'unknown']));
        }

        $outcome = match ($result->status) {
            GatewayPaymentStatus::Paid, GatewayPaymentStatus::Authorized => 'paid',
            GatewayPaymentStatus::Failed => 'failed',
            GatewayPaymentStatus::Pending => 'pending',
        };

        return $this->redirect(LocalizedUrls::route('storefront.order', ['order' => $payment->orderPublicId, self::QUERY => $outcome]));
    }

    /** 302 thân rỗng (endpoint API: không trả trang HTML "Redirecting to…"). */
    private function redirect(string $url): RedirectResponse
    {
        $response = redirect()->to($url);
        $response->setContent('');

        return $response;
    }
}
