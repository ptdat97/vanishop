<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Ordering\Contracts\CustomerOrders;
use Modules\Payment\Contracts\Payments;
use Modules\Returns\Contracts\Returns;
use Modules\Shared\Application\IdempotencyStore;
use Modules\Storefront\Application\OrderPresenter;
use Modules\Storefront\Application\PaymentPresenter;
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
    public const TOKEN_HEADER = 'X-Vani-Order-Token';

    private const IDEMPOTENCY_HEADER = 'Idempotency-Key';

    public function __construct(
        private readonly CustomerOrders $orders,
        private readonly OrderPresenter $presenter,
    ) {}

    public function track(TrackOrderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $order = $this->orders->track($data['number'], $data['phone']);
        abort_if($order === null, 404, __('ordering::messages.not_found'));

        return response()->json(['data' => $this->presenter->present($order)]);
    }

    public function show(Request $request, string $order): JsonResponse
    {
        $detail = $this->orders->show($order, (string) $request->headers->get(self::TOKEN_HEADER, ''));
        abort_if($detail === null, 404, __('ordering::messages.not_found'));

        return response()->json(['data' => $this->presenter->present($detail)]);
    }

    /**
     * Khách gửi yêu cầu đổi/trả cho dòng đã giao (trong hạn đổi trả).
     */
    public function requestReturn(ReturnRequestForm $request, string $order, Returns $returns, IdempotencyStore $idempotency): JsonResponse
    {
        // Cùng hợp đồng đầu vào với form đổi trả của Blade (ADR-044).
        $orderToken = (string) $request->headers->get(self::TOKEN_HEADER, '');
        $detail = $this->orders->show($order, $orderToken);
        abort_if($detail === null, 404, __('ordering::messages.not_found'));

        $input = $request->toReturnInput();
        $key = (string) $request->headers->get(self::IDEMPOTENCY_HEADER, '');
        abort_if(preg_match('/^[A-Za-z0-9_-]{8,128}$/', $key) !== 1, 400, __('checkout::messages.idempotency_key_required'));

        $scope = 'storefront:return:'.$detail->id;
        $requestHash = $this->returnRequestHash($detail->id, $input);
        $stored = $idempotency->claim($scope, $key, $requestHash);
        if ($stored !== null) {
            $body = $stored->body;
            if (isset($body['_return_public_id']) && count($body) === 1) {
                $body = ['data' => $this->presenter->present($this->orders->show($order, $orderToken))];
                $idempotency->complete($scope, $key, $stored->status, $body);
            }

            return response()->json($body, $stored->status, ['Idempotent-Replayed' => 'true']);
        }

        try {
            DB::transaction(function () use ($detail, $input, $returns, $idempotency, $scope, $key): void {
                $created = $returns->request($detail->id, $input['lines'], $input['reason_code'], $input['note'], 'customer', $input['exchanges']);
                if ($input['photos'] !== []) {
                    $returns->attachPhotos($detail->id, $created->publicId, $input['photos'], 'customer');
                }

                // Order-detail hooks are not transaction-safe; persist the created resource before rendering its response.
                $idempotency->complete($scope, $key, 201, ['_return_public_id' => $created->publicId]);
            });
        } catch (\Throwable $exception) {
            $idempotency->release($scope, $key);

            throw $exception;
        }

        $body = ['data' => $this->presenter->present($this->orders->show($order, $orderToken))];
        $idempotency->complete($scope, $key, 201, $body);

        return response()->json($body, 201);
    }

    public function cancelReturn(Request $request, string $order, string $return, Returns $returns): JsonResponse
    {
        $detail = $this->orders->show($order, (string) $request->headers->get(self::TOKEN_HEADER, ''));
        abort_if($detail === null, 404, __('ordering::messages.not_found'));
        $returns->cancel($detail->id, $return, 'customer');

        return response()->json(['data' => $this->presenter->present($this->orders->show($order, (string) $request->headers->get(self::TOKEN_HEADER, '')))]);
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
        $detail = $this->orders->show($order, (string) $request->headers->get(self::TOKEN_HEADER, ''));
        abort_if($detail === null, 404, __('ordering::messages.not_found'));
        $returns->attachPhotos($detail->id, $return, array_values($data['photos']), 'customer');

        return response()->json(['data' => $this->presenter->present($this->orders->show($order, (string) $request->headers->get(self::TOKEN_HEADER, '')))]);
    }

    public function markReturnShipped(ReturnShippedRequest $request, string $order, string $return, Returns $returns): JsonResponse
    {
        $data = $request->validated();
        $detail = $this->orders->show($order, (string) $request->headers->get(self::TOKEN_HEADER, ''));
        abort_if($detail === null, 404, __('ordering::messages.not_found'));
        $returns->markShipped($detail->id, $return, $data['tracking_number'] ?? null, 'customer');

        return response()->json(['data' => $this->presenter->present($this->orders->show($order, (string) $request->headers->get(self::TOKEN_HEADER, '')))]);
    }

    /**
     * Thanh toán lại (0.3.75, §3.11-2): đơn online chưa trả, còn hạn; `gateway` tuỳ chọn để đổi sang cổng online khác.
     * Trả khoản thanh toán (kèm `action` mới của cổng).
     */
    public function retryPayment(RetryPaymentRequest $request, string $order, Payments $payments, PaymentPresenter $paymentPresenter): JsonResponse
    {
        $data = $request->validated();
        $detail = $this->orders->show($order, (string) $request->headers->get(self::TOKEN_HEADER, ''));
        abort_if($detail === null, 404, __('ordering::messages.not_found'));

        return response()->json(['data' => $paymentPresenter->present($payments->retry($detail->id, $data['gateway'] ?? null))]);
    }

    /**
     * Khách xác nhận đã nhận hàng (0.3.78, §3.11-1); `waive_returns` = không đổi trả đơn này.
     */
    public function confirmReceived(OrderReceivedRequest $request, string $order): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => $this->presenter->present(
            $this->orders->confirmReceived($order, (string) $request->headers->get(self::TOKEN_HEADER, ''), (bool) ($data['waive_returns'] ?? false)),
        )]);
    }

    public function cancel(CancelOrderRequest $request, string $order): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => $this->presenter->present(
            $this->orders->cancel($order, (string) $request->headers->get(self::TOKEN_HEADER, ''), $data['reason'] ?? '', $data['reason_code'] ?? null),
        )]);
    }

    /**
     * @param  array{lines: array<int, int>, exchanges: array<int, int>, reason_code: string, note: string|null, photos: list<UploadedFile>}  $input
     */
    private function returnRequestHash(int $orderId, array $input): string
    {
        $photoHashes = [];
        foreach ($input['photos'] as $photo) {
            $path = $photo->getRealPath();
            $hash = $path === false ? false : hash_file('sha256', $path);
            if ($hash === false) {
                throw new \RuntimeException('Unable to fingerprint a return attachment.');
            }
            $photoHashes[] = $hash;
        }

        return hash('sha256', json_encode([
            $orderId, $input['lines'], $input['exchanges'], $input['reason_code'], $input['note'], $photoHashes,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
