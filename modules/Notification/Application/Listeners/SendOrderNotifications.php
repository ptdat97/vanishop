<?php

declare(strict_types=1);

namespace Modules\Notification\Application\Listeners;

use Illuminate\Support\Facades\Log;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Fulfillment\Contracts\ShipmentReader;
use Modules\Fulfillment\Events\ShipmentStatusChanged;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Notifier;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Events\OrderAmountChanged;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Events\OrderLinesCancelled;
use Modules\Ordering\Events\OrderLineVariantChanged;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreCurrency;
use Modules\Shared\Support\StoreLocale;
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
        private readonly ShipmentReader $shipments,
        private readonly MoneyFormatter $money,
        private readonly CurrentContext $context,
    ) {}

    public function orderPlaced(OrderPlaced $event): void
    {
        $this->send($event->orderId, 'order_placed', "order_placed:{$event->orderId}", fn (OrderData $order): array => [
            'items' => $this->items($order->id),
            ...($order->source === 'exchange' ? ['original_order_number' => $this->originalNumber($order)] : []),
        ]);
    }

    public function orderCancelled(OrderCancelled $event): void
    {
        $this->send($event->orderId, 'order_cancelled', "order_cancelled:{$event->orderId}");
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

    /**
     * Cửa hàng sửa đơn trước khi giao. Lý do nhân viên ghi là nội bộ nên không có trong tin.
     *
     * @param  int  $difference  tổng đơn tăng (dương) hoặc giảm (âm)
     */
    private function orderUpdated(int $orderId, string $changeId, string $kind, int $difference): void
    {
        $this->send($orderId, 'order_updated', "order_updated:{$changeId}", function (OrderData $order, string $locale) use ($kind, $difference): array {
            $money = fn (int $amount): string => $this->money->format(Money::of($amount, $order->currencyCode), $locale);
            $text = fn (string $key, array $replace = []): string => __("notification::messages.order_updated.{$key}", $replace, $locale);

            return [
                'change' => $text("changes.{$kind}"),
                'items' => $this->items($order->id),
                'total_note' => $difference === 0 ? '' : $text($difference > 0 ? 'total_increased' : 'total_decreased', ['amount' => $money(abs($difference))]),
                'payment_note' => match (true) {
                    $order->dueOnDelivery > 0 => $text('due_on_delivery', ['amount' => $money($order->dueOnDelivery)]),
                    // Phần giảm có thể mới chỉ trừ vào khoản thu thêm chưa thu, nên không khẳng định có tiền hoàn.
                    $difference < 0 && in_array($order->paymentStatus, ['paid', 'partially_refunded'], true) => $text('refund'),
                    default => '',
                },
            ];
        });
    }

    public function shipmentStatusChanged(ShipmentStatusChanged $event): void
    {
        $type = match ($event->to) {
            'picked_up', 'in_transit' => 'shipment_shipped',
            'delivered' => 'shipment_delivered',
            default => null,
        };
        if ($type === null) {
            return;
        }

        $this->send($event->orderId, $type, "{$type}:{$event->shipmentId}", function (OrderData $order) use ($event): array {
            foreach ($this->shipments->forOrder($order->id) as $shipment) {
                if ($shipment->id === $event->shipmentId) {
                    return ['carrier' => $shipment->carrierLabel, 'tracking_number' => (string) $shipment->trackingNumber];
                }
            }

            return [];
        });
    }

    private function originalNumber(OrderData $order): string
    {
        return $order->parentOrderId === null ? '' : ($this->orders->numbers([$order->parentOrderId])[$order->parentOrderId] ?? '');
    }

    /** Món còn trong đơn, mỗi dòng một món: `- 2 × Đầm lụa (Đen / M)`. */
    private function items(int $orderId): string
    {
        return implode("\n", array_map(function (OrderLineData $line): string {
            $variant = VariantOptionsText::label($line->variantOptions);

            return "- {$line->quantity} × {$line->productName}".($variant === '' ? '' : " ({$variant})");
        }, array_filter($this->orders->lines($orderId), fn (OrderLineData $line): bool => $line->quantity > 0)));
    }

    /**
     * @param  (callable(OrderData, string): array<string, string>)|null  $extra
     */
    private function send(int $orderId, string $type, string $key, ?callable $extra = null): void
    {
        try {
            $this->context->runAs(ContextScope::system("notification {$type}"), function () use ($orderId, $type, $key, $extra): void {
                $order = $this->orders->find($orderId);
                if ($order === null) {
                    return;
                }

                // Đơn thay thế khi đổi hàng do hệ thống tạo: tin riêng, cùng khoá idempotency với tin đặt đơn.
                if ($type === 'order_placed' && $order->source === 'exchange') {
                    $type = 'exchange_placed';
                }

                $locale = $order->locale ?? StoreLocale::default();
                $recipient = new Recipient(
                    phone: $order->recipient['phone'] !== '' ? $order->recipient['phone'] : null,
                    email: $order->recipient['email'] ?? null,
                    name: $order->recipient['full_name'],
                    customerId: $order->customerId,
                    locale: $order->locale,
                );
                $variables = [
                    'store_name' => (string) config('app.name'),
                    'customer_name' => $order->recipient['full_name'],
                    'order_number' => $order->number,
                    'total' => $this->money->format(Money::of($order->totalAmount, $order->currencyCode), $locale),
                    'import_duties_note' => $order->currencyCode === StoreCurrency::code() ? '' : __('notification::messages.import_duties_note', [], $locale),
                    'order_url' => LocalizedUrls::route('storefront.track', ['number' => $order->number], $locale),
                    ...($extra === null ? [] : $extra($order, $locale)),
                ];

                $this->notifier->notify(new NotificationRequest($type, $key, $recipient, $variables));
            });
        } catch (Throwable $exception) {
            report($exception);
            Log::error('Không xếp hàng được thông báo.', ['type' => $type, 'order_id' => $orderId, 'error' => $exception->getMessage()]);
        }
    }
}
