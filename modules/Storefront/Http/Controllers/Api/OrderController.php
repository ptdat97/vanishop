<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Ordering\Contracts\CustomerOrders;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Payment\Contracts\Payments;
use Modules\Returns\Contracts\Returns;
use Modules\Storefront\Application\OrderPresenter;
use Modules\Storefront\Application\PaymentPresenter;
use Modules\Storefront\Application\ReturnFormPresenter;
use Modules\Storefront\Application\ReturnSubmission;
use Modules\Storefront\Http\Requests\CancelOrderRequest;
use Modules\Storefront\Http\Requests\OrderReceivedRequest;
use Modules\Storefront\Http\Requests\RetryPaymentRequest;
use Modules\Storefront\Http\Requests\ReturnPhotosRequest;
use Modules\Storefront\Http\Requests\ReturnRequestForm;
use Modules\Storefront\Http\Requests\ReturnShippedRequest;
use Modules\Storefront\Http\Requests\TrackOrderRequest;

/**
 * Đơn của khách vãng lai: tra cứu bằng số đơn + SĐT (thông tin bị che), xem/huỷ bằng access token trả lúc đặt.
 */
final class OrderController
{
    public const string TOKEN_HEADER = 'X-Vani-Order-Token';

    private const string IDEMPOTENCY_HEADER = 'Idempotency-Key';

    public function __construct(
        private readonly CustomerOrders $orders,
        private readonly OrderPresenter $presenter,
    ) {}

    public function track(TrackOrderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $order = $this->orders->track($data['number'], $data['phone']);
        abort_if($order === null, 404, __('ordering::messages.not_found'));

        return response()->json(['data' => $this->presenter->detail($order)]);
    }

    public function show(Request $request, string $order): JsonResponse
    {
        return response()->json(['data' => $this->presenter->detail($this->authorized($request, $order))]);
    }

    /**
     * Dữ liệu form đổi/trả (0.5.165, G37): dòng còn trả được kèm lựa chọn đổi size/màu cùng mẫu, lý do đang bật, hạn —
     * cùng `ReturnFormPresenter` với trang đơn Blade. `data: null` khi không còn gì trả được. Quyền như GET /orders/{order}.
     */
    public function returnForm(Request $request, string $order, ReturnFormPresenter $form): JsonResponse
    {
        return response()->json(['data' => $form->forApi($this->presenter->detail($this->authorized($request, $order)))]);
    }

    /**
     * Khách gửi yêu cầu đổi/trả cho dòng đã giao (trong hạn đổi trả).
     */
    public function requestReturn(ReturnRequestForm $request, string $order, ReturnSubmission $submission): JsonResponse
    {
        // Cùng hợp đồng đầu vào và cùng luồng với form đổi trả của Blade (ADR-044).
        $detail = $this->authorized($request, $order);

        $key = (string) $request->headers->get(self::IDEMPOTENCY_HEADER, '');
        abort_if(preg_match('/^[A-Za-z0-9_-]{8,128}$/', $key) !== 1, 400, __('checkout::messages.idempotency_key_required'));

        $submitted = $submission->submit($detail->id, $request->toReturnInput(), $key);

        return response()->json(
            ['data' => $this->presenter->detail($this->authorized($request, $order))],
            201,
            $submitted['replayed'] ? ['Idempotent-Replayed' => 'true'] : [],
        );
    }

    public function cancelReturn(Request $request, string $order, string $return, Returns $returns): JsonResponse
    {
        $detail = $this->authorized($request, $order);
        $returns->cancel($detail->id, $return, 'customer');

        return response()->json(['data' => $this->presenter->detail($this->authorized($request, $order))]);
    }

    /**
     * Khách báo đã gửi hàng về (0.3.74): yêu cầu đã duyệt → đang gửi về, mã vận đơn trả tuỳ chọn.
     */
    /**
     * Gửi thêm ảnh (multipart `photos[]`) cho yêu cầu đổi trả còn mở — L16. Trả đơn (kèm `returns[].attachments`).
     */
    public function addReturnPhotos(ReturnPhotosRequest $request, string $order, string $return, Returns $returns): JsonResponse
    {
        $data = $request->validated();
        $detail = $this->authorized($request, $order);
        $returns->attachPhotos($detail->id, $return, array_values($data['photos']), 'customer');

        return response()->json(['data' => $this->presenter->detail($this->authorized($request, $order))]);
    }

    public function markReturnShipped(ReturnShippedRequest $request, string $order, string $return, Returns $returns): JsonResponse
    {
        $data = $request->validated();
        $detail = $this->authorized($request, $order);
        $returns->markShipped($detail->id, $return, $data['tracking_number'] ?? null, 'customer');

        return response()->json(['data' => $this->presenter->detail($this->authorized($request, $order))]);
    }

    /**
     * Thanh toán lại (0.3.75, §3.11-2): đơn online chưa trả, còn hạn; `gateway` tuỳ chọn để đổi sang cổng online khác.
     * Trả khoản thanh toán (kèm `action` mới của cổng).
     */
    public function retryPayment(RetryPaymentRequest $request, string $order, Payments $payments, PaymentPresenter $paymentPresenter): JsonResponse
    {
        $data = $request->validated();
        $detail = $this->authorized($request, $order);

        return response()->json(['data' => $paymentPresenter->present($payments->retry($detail->id, $data['gateway'] ?? null))]);
    }

    /**
     * Đổi đơn chuyển khoản chưa trả sang trả khi nhận hàng (`payment.switchable_to_cod`). Trả khoản thanh toán mới; gửi lặp
     * trả lại khoản đó.
     */
    public function switchToCod(Request $request, string $order, Payments $payments, PaymentPresenter $paymentPresenter): JsonResponse
    {
        return response()->json(['data' => $paymentPresenter->present($payments->switchToCod($this->authorized($request, $order)->id))]);
    }

    /**
     * Khách xác nhận đã nhận hàng (0.3.78, §3.11-1); `waive_returns` = không đổi trả đơn này.
     */
    public function confirmReceived(OrderReceivedRequest $request, string $order): JsonResponse
    {
        $data = $request->validated();

        $waive = (bool) ($data['waive_returns'] ?? false);
        $token = (string) $request->headers->get(self::TOKEN_HEADER, '');
        $customerId = $this->customerId($request);

        return response()->json(['data' => $this->presenter->detail(
            $customerId !== null && $this->orders->show($order, $token) === null
                ? $this->orders->confirmReceivedForCustomer($customerId, $order, $waive)
                : $this->orders->confirmReceived($order, $token, $waive),
        )]);
    }

    public function cancel(CancelOrderRequest $request, string $order): JsonResponse
    {
        $data = $request->validated();

        $token = (string) $request->headers->get(self::TOKEN_HEADER, '');
        $customerId = $this->customerId($request);

        return response()->json(['data' => $this->presenter->detail(
            $customerId !== null && $this->orders->show($order, $token) === null
                ? $this->orders->cancelForCustomer($customerId, $order, $data['reason'] ?? '', $data['reason_code'] ?? null)
                : $this->orders->cancel($order, $token, $data['reason'] ?? '', $data['reason_code'] ?? null),
        )]);
    }

    /**
     * Đơn theo `X-Vani-Order-Token`, hoặc của chính khách đăng nhập (Bearer / phiên cùng nguồn — 0.5.165, G38), như trang
     * đơn Blade. Không có quyền → 404 (không lộ đơn tồn tại).
     */
    private function authorized(Request $request, string $order): OrderDetail
    {
        $token = (string) $request->headers->get(self::TOKEN_HEADER, '');
        $detail = $token === '' ? null : $this->orders->show($order, $token);
        $customerId = $this->customerId($request);
        $detail ??= $customerId === null ? null : $this->orders->showForCustomer($customerId, $order);
        abort_if($detail === null, 404, __('ordering::messages.not_found'));

        return $detail;
    }

    private function customerId(Request $request): ?int
    {
        $customer = $request->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE);

        return $customer === null ? null : (int) $customer->id;
    }
}
