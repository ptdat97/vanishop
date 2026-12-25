<?php

declare(strict_types=1);

namespace Modules\Notification\Application\Listeners;

use Modules\Notification\Application\OrderItemsText;
use Modules\Notification\Application\StaffAlertSettings;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Notifier;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreLocale;
use Throwable;

/**
 * Báo nhân viên có đơn khách vừa đặt (`staff_order_placed`, L153): mỗi địa chỉ một tin. Đơn nhân viên tạo hộ và đơn thay thế
 * khi đổi hàng không báo. Tin không chép SĐT, địa chỉ của khách: nhân viên mở đơn trong Admin để xem theo quyền.
 */
final class AlertStaffOfNewOrder
{
    public const string TYPE = 'staff_order_placed';

    private const array SILENT_SOURCES = ['admin', 'exchange'];

    public function __construct(
        private readonly Notifier $notifier,
        private readonly OrderReader $orders,
        private readonly OrderItemsText $items,
        private readonly StaffAlertSettings $settings,
        private readonly MoneyFormatter $money,
        private readonly CurrentContext $context,
    ) {}

    /** Lỗi xếp hàng tin không làm hỏng việc đặt đơn. */
    public function handle(OrderPlaced $event): void
    {
        try {
            $emails = $this->settings->newOrderEmails();
            if ($emails !== []) {
                $this->context->runAs(ContextScope::system('notification '.self::TYPE), fn () => $this->alert($event->orderId, $emails));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  list<string>  $emails
     */
    private function alert(int $orderId, array $emails): void
    {
        $order = $this->orders->find($orderId);
        if ($order === null || in_array($order->source, self::SILENT_SOURCES, true)) {
            return;
        }

        $locale = StoreLocale::default();
        $money = fn (int $amount): string => $this->money->format(Money::of($amount, $order->currencyCode), $locale);
        $variables = [
            'store_name' => (string) config('app.name'),
            'customer_name' => $order->recipient['full_name'],
            'order_number' => $order->number,
            'total' => $money($order->totalAmount),
            'items' => $this->items->forOrder($order->id),
            'payment_note' => $order->dueOnDelivery > 0
                ? __('notification::messages.staff_order_placed.due_on_delivery', ['amount' => $money($order->dueOnDelivery)], $locale)
                : __('notification::messages.staff_order_placed.'.($order->paymentStatus === 'paid' ? 'paid' : 'awaiting_payment'), [], $locale),
            'order_url' => route('admin.orders.orders.show', ['order' => $order->id]),
        ];
        foreach ($emails as $email) {
            $this->notifier->notify(new NotificationRequest(self::TYPE, self::TYPE.":{$order->id}:".sha1($email), new Recipient(email: $email, locale: $locale), $variables));
        }
    }
}
