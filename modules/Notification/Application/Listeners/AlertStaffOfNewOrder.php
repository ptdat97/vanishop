<?php

declare(strict_types=1);

namespace Modules\Notification\Application\Listeners;

use Modules\Notification\Application\OrderItemsText;
use Modules\Notification\Application\StaffAlerts;
use Modules\Notification\Application\StaffAlertSettings;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;

/**
 * Báo nhân viên có đơn khách vừa đặt (`staff_order_placed`, L153): mỗi địa chỉ một tin. Đơn thay thế khi đổi hàng
 * không báo. Tin không chép SĐT, địa chỉ của khách: nhân viên mở đơn trong Admin để xem theo quyền.
 */
final class AlertStaffOfNewOrder
{
    public const string TYPE = 'staff_order_placed';

    public function __construct(
        private readonly StaffAlerts $alerts,
        private readonly OrderReader $orders,
        private readonly OrderItemsText $items,
        private readonly MoneyFormatter $money,
    ) {}

    public function handle(OrderPlaced $event): void
    {
        $this->alerts->send(StaffAlertSettings::NEW_ORDER_EMAILS, self::TYPE, (string) $event->orderId, fn (string $locale): ?array => $this->variables($event->orderId, $locale));
    }

    /**
     * @return array<string, string>|null
     */
    private function variables(int $orderId, string $locale): ?array
    {
        $order = $this->orders->find($orderId);
        if ($order === null || $order->source === 'exchange') {
            return null;
        }
        $money = fn (int $amount): string => $this->money->format(Money::of($amount, $order->currencyCode), $locale);

        return [
            'customer_name' => $order->recipient['full_name'],
            'order_number' => $order->number,
            'total' => $money($order->totalAmount),
            'items' => $this->items->forOrder($order->id)->text,
            'payment_note' => $order->dueOnDelivery > 0
                ? __('notification::messages.staff_order_placed.due_on_delivery', ['amount' => $money($order->dueOnDelivery)], $locale)
                : __('notification::messages.staff_order_placed.'.($order->paymentStatus === 'paid' ? 'paid' : 'awaiting_payment'), [], $locale),
            'order_url' => route('admin.orders.orders.show', ['order' => $order->id]),
        ];
    }
}
