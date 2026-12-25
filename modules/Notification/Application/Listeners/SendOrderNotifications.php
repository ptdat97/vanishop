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
        private readonly CurrentContext $context,
    ) {}

    public function orderPlaced(OrderPlaced $event): void
    {
        $this->send($event->orderId, 'order_placed', $this->messages->placed(...));
    }

    public function orderCancelled(OrderCancelled $event): void
    {
        $this->send($event->orderId, 'order_cancelled', $this->messages->cancelled(...));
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

    private function orderUpdated(int $orderId, string $changeId, string $kind, int $difference): void
    {
        $this->send($orderId, 'order_updated', fn (OrderData $order): NotificationRequest => $this->messages->updated($order, $changeId, $kind, $difference));
    }

    public function shipmentStatusChanged(ShipmentStatusChanged $event): void
    {
        $type = OrderMessages::shipmentType($event->to);
        if ($type === null) {
            return;
        }

        $this->send($event->orderId, $type, function (OrderData $order) use ($event, $type): NotificationRequest {
            $found = null;
            foreach ($this->shipments->forOrder($order->id) as $shipment) {
                $found = $shipment->id === $event->shipmentId ? $shipment : $found;
            }

            return $this->messages->shipment($order, $type, $event->shipmentId, $found);
        });
    }

    /**
     * @param  Closure(OrderData): NotificationRequest  $message
     */
    private function send(int $orderId, string $type, Closure $message): void
    {
        try {
            $this->context->runAs(ContextScope::system("notification {$type}"), function () use ($orderId, $message): void {
                $order = $this->orders->find($orderId);
                if ($order !== null) {
                    $this->notifier->notify($message($order));
                }
            });
        } catch (Throwable $exception) {
            report($exception);
            Log::error('Không xếp hàng được thông báo.', ['type' => $type, 'order_id' => $orderId, 'error' => $exception->getMessage()]);
        }
    }
}
