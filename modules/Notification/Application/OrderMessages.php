<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Fulfillment\Contracts\Data\ShipmentView;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreCurrency;
use Modules\Shared\Support\StoreLocale;

/**
 * Tin gửi khách về đơn: người nhận và biến của mẫu theo từng loại tin. Dùng chung cho tin tự gửi (`SendOrderNotifications`)
 * và tin nhân viên chép tay (`OrderMessagePanel`), nên hai bên không lệch nội dung.
 */
final class OrderMessages
{
    public function __construct(
        private readonly OrderReader $orders,
        private readonly OrderItemsText $items,
        private readonly MoneyFormatter $money,
    ) {}

    /** Đơn thay thế khi đổi hàng do hệ thống tạo: tin riêng, cùng khoá idempotency với tin đặt đơn. */
    public function placed(OrderData $order): NotificationRequest
    {
        $exchange = $order->source === 'exchange';

        return $this->request($order, $exchange ? 'exchange_placed' : 'order_placed', "order_placed:{$order->id}", [
            'items' => $this->items->forOrder($order->id),
            ...($exchange ? ['original_order_number' => $this->originalNumber($order)] : []),
        ]);
    }

    public function cancelled(OrderData $order): NotificationRequest
    {
        return $this->request($order, 'order_cancelled', "order_cancelled:{$order->id}");
    }

    /**
     * Cửa hàng sửa đơn trước khi giao. Lý do nhân viên ghi là nội bộ nên không có trong tin.
     *
     * @param  int  $difference  tổng đơn tăng (dương) hoặc giảm (âm)
     */
    public function updated(OrderData $order, string $changeId, string $kind, int $difference): NotificationRequest
    {
        $locale = $this->locale($order);
        $money = fn (int $amount): string => $this->money->format(Money::of($amount, $order->currencyCode), $locale);
        $text = fn (string $key, array $replace = []): string => __("notification::messages.order_updated.{$key}", $replace, $locale);

        return $this->request($order, 'order_updated', "order_updated:{$changeId}", [
            'change' => $text("changes.{$kind}"),
            'items' => $this->items->forOrder($order->id),
            'total_note' => $difference === 0 ? '' : $text($difference > 0 ? 'total_increased' : 'total_decreased', ['amount' => $money(abs($difference))]),
            'payment_note' => match (true) {
                $order->dueOnDelivery > 0 => $text('due_on_delivery', ['amount' => $money($order->dueOnDelivery)]),
                // Phần giảm có thể mới chỉ trừ vào khoản thu thêm chưa thu, nên không khẳng định có tiền hoàn.
                $difference < 0 && in_array($order->paymentStatus, ['paid', 'partially_refunded'], true) => $text('refund'),
                default => '',
            },
        ]);
    }

    /** Loại tin ứng với trạng thái vận đơn lúc vừa đổi; null khi trạng thái không báo khách. */
    public static function shipmentType(string $status): ?string
    {
        return match ($status) {
            'picked_up', 'in_transit' => 'shipment_shipped',
            'delivered' => 'shipment_delivered',
            default => null,
        };
    }

    public function shipment(OrderData $order, string $type, int $shipmentId, ?ShipmentView $shipment): NotificationRequest
    {
        return $this->request($order, $type, "{$type}:{$shipmentId}", $shipment === null ? [] : [
            'carrier' => $shipment->carrierLabel, 'tracking_number' => (string) $shipment->trackingNumber,
        ]);
    }

    /**
     * @param  array<string, string>  $extra
     */
    private function request(OrderData $order, string $type, string $key, array $extra = []): NotificationRequest
    {
        $locale = $this->locale($order);

        return new NotificationRequest($type, $key, new Recipient(
            phone: $order->recipient['phone'] !== '' ? $order->recipient['phone'] : null,
            email: $order->recipient['email'] ?? null,
            name: $order->recipient['full_name'],
            customerId: $order->customerId,
            locale: $order->locale,
        ), [
            'store_name' => (string) config('app.name'),
            'customer_name' => $order->recipient['full_name'],
            'order_number' => $order->number,
            'total' => $this->money->format(Money::of($order->totalAmount, $order->currencyCode), $locale),
            'import_duties_note' => $order->currencyCode === StoreCurrency::code() ? '' : __('notification::messages.import_duties_note', [], $locale),
            'order_url' => LocalizedUrls::route('storefront.track', ['number' => $order->number], $locale),
            ...$extra,
        ]);
    }

    private function locale(OrderData $order): string
    {
        return $order->locale ?? StoreLocale::default();
    }

    private function originalNumber(OrderData $order): string
    {
        return $order->parentOrderId === null ? '' : ($this->orders->numbers([$order->parentOrderId])[$order->parentOrderId] ?? '');
    }
}
