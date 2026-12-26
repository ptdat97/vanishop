<?php

declare(strict_types=1);

namespace Modules\Notification\Application\Listeners;

use Closure;
use Illuminate\Support\Facades\Log;
use Modules\Fulfillment\Contracts\ShipmentReader;
use Modules\Fulfillment\Events\ShipmentStatusChanged;
use Modules\Notification\Application\OrderMessages;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Notifier;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Events\OrderAmountChanged;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Events\OrderLinesCancelled;
use Modules\Ordering\Events\OrderLineVariantChanged;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Ordering\Events\UndeliveredLinesSettled;
use Modules\Payment\Contracts\Payments;
use Modules\Payment\Events\PaymentCaptured;
use Modules\Payment\Events\PaymentInstructed;
use Modules\Payment\Events\RefundCompleted;
use Modules\Returns\Contracts\Data\ReturnView;
use Modules\Returns\Contracts\Returns;
use Modules\Returns\Events\ReturnRequested;
use Modules\Returns\Events\ReturnStatusChanged;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Throwable;

/**
 * Tin giao dịch theo domain event (không cần consent marketing). Gửi tới liên hệ trên snapshot đơn.
 * Lỗi xếp hàng tin không làm hỏng nghiệp vụ.
 */
final class SendOrderNotifications
{
    public function __construct(
        private readonly Notifier $notifier,
        private readonly OrderReader $orders,
        private readonly OrderMessages $messages,
        private readonly ShipmentReader $shipments,
        private readonly Payments $payments,
        private readonly Returns $returns,
        private readonly CurrentContext $context,
    ) {}

    public function orderPlaced(OrderPlaced $event): void
    {
        $this->send($event->orderId, 'order_placed', $this->messages->placed(...));
    }

    public function orderCancelled(OrderCancelled $event): void
    {
        $this->send($event->orderId, 'order_cancelled', fn (OrderData $order): NotificationRequest => $this->messages->cancelled($order, $event->reason));
    }

    /** Phí giao, thêm hàng, đổi mẫu (L117). */
    public function orderAmountChanged(OrderAmountChanged $event): void
    {
        $this->orderUpdated($event->orderId, $event->changeId, $event->kind, $event->toTotal - $event->fromTotal);
    }

    public function orderLinesCancelled(OrderLinesCancelled $event): void
    {
        $this->orderUpdated($event->orderId, $event->cancellationId, 'lines_cancelled', -$event->amount);
    }

    public function orderLineVariantChanged(OrderLineVariantChanged $event): void
    {
        $this->orderUpdated($event->orderId, $event->changeId, 'line_variant_changed', 0);
    }

    public function undeliveredSettled(UndeliveredLinesSettled $event): void
    {
        $this->send($event->orderId, 'order_settled', fn (OrderData $order): NotificationRequest => $this->messages->settled($order, $event->settlementId, $event->toTotal - $event->fromTotal));
    }

    private function orderUpdated(int $orderId, string $changeId, string $kind, int $difference): void
    {
        // Đơn chỉ sửa được trước khi giao; đã giao xong mà còn đổi là lần chốt theo phần đã giao, có tin riêng.
        $this->send($orderId, 'order_updated', fn (OrderData $order): ?NotificationRequest => $order->fulfillmentStatus === 'delivered' ? null : $this->messages->updated($order, $changeId, $kind, $difference));
    }

    public function shipmentStatusChanged(ShipmentStatusChanged $event): void
    {
        $type = OrderMessages::shipmentType($event->to);
        if ($type === null) {
            return;
        }

        $this->send($event->orderId, $type, fn (OrderData $order): NotificationRequest => $this->messages->shipment($order, $type, $event->shipmentId, $this->shipments->forOrder($order->id)));
    }

    /** Khách tự trả (chuyển khoản): gửi tài khoản nhận tiền và hạn trả. Đơn vừa huỷ hoặc đã trả thì thôi. */
    public function paymentInstructed(PaymentInstructed $event): void
    {
        $this->send($event->orderId, 'payment_request', function (OrderData $order) use ($event): ?NotificationRequest {
            $payment = $this->payments->view($event->paymentPublicId);

            return $payment === null || $payment->status !== 'pending' || $order->status->value === 'cancelled' ? null : $this->messages->paymentRequest($order, $payment);
        });
    }

    /** Tiền thu khi giao đã có tin "đã giao"; tiền về sau khi đơn huỷ thì hệ thống tự hoàn và khách nhận tin hoàn tiền. */
    public function paymentCaptured(PaymentCaptured $event): void
    {
        $this->send($event->orderId, 'payment_received', fn (OrderData $order): ?NotificationRequest => $order->status->value === 'cancelled' || $this->payments->collectsOnDelivery($event->gatewayCode)
            ? null
            : $this->messages->paymentReceived($order, (string) $event->paymentId, $event->amount));
    }

    public function refundCompleted(RefundCompleted $event): void
    {
        $this->send($event->orderId, 'refund_completed', fn (OrderData $order): NotificationRequest => $this->messages->refunded($order, (string) $event->refundId, $event->amount));
    }

    /** Chính sách tự duyệt thì khách chỉ nhận tin đã duyệt. */
    public function returnRequested(ReturnRequested $event): void
    {
        $this->returnUpdated($event->orderId, $event->returnId, 'requested');
    }

    public function returnStatusChanged(ReturnStatusChanged $event): void
    {
        $this->returnUpdated($event->orderId, $event->returnId, $event->to);
    }

    private function returnUpdated(int $orderId, int $returnId, string $status): void
    {
        $this->send($orderId, "return_{$status}", function (OrderData $order) use ($returnId, $status): ?NotificationRequest {
            $return = array_find($this->returns->forOrder($order->id), fn (ReturnView $return): bool => $return->id === $returnId);

            return $return?->status === $status ? $this->messages->returned($order, $return) : null;
        });
    }

    /**
     * @param  Closure(OrderData): ?NotificationRequest  $message
     */
    private function send(int $orderId, string $type, Closure $message): void
    {
        try {
            $this->context->runAs(ContextScope::system("notification {$type}"), function () use ($orderId, $message): void {
                $order = $this->orders->find($orderId);
                $request = $order === null ? null : $message($order);
                if ($request !== null) {
                    $this->notifier->notify($request);
                }
            });
        } catch (Throwable $exception) {
            report($exception);
            Log::error('Không xếp hàng được thông báo.', ['type' => $type, 'order_id' => $orderId, 'error' => $exception->getMessage()]);
        }
    }
}
