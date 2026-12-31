<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Fulfillment\Contracts\Data\ShipmentView;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Contracts\Data\PaymentView;
use Modules\Payment\Contracts\Payments;
use Modules\Returns\Contracts\Data\ReturnView;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreCurrency;
use Modules\Shared\Support\StoreLocale;

/**
 * Tin gửi khách về đơn: người nhận và biến của mẫu theo từng loại tin. Dùng chung cho tin tự gửi (`SendOrderNotifications`)
 * và tin nhân viên chép tay (`OrderMessagePanel`), nên hai bên không lệch nội dung.
 */
final class OrderMessages
{
    /** Lý do huỷ do hệ thống ghi khi đơn trả trước hết hạn thanh toán. */
    private const string PAYMENT_TIMEOUT = 'payment_timeout';

    /** Loại tin kèm ảnh từng món. */
    public const array WITH_IMAGES = [
        'order_placed', 'exchange_placed', 'order_updated', 'order_settled', 'shipment_shipped', 'shipment_delivered', 'shipment_part_delivered',
        'return_requested', 'return_approved', 'return_received', 'return_resolved', 'return_rejected',
    ];

    public function __construct(
        private readonly OrderReader $orders,
        private readonly OrderItemsText $items,
        private readonly MoneyFormatter $money,
        private readonly ReturnAddress $returnAddress,
        private readonly Payments $payments,
    ) {}

    /** Đơn thay thế khi đổi hàng do hệ thống tạo: tin riêng, cùng khoá idempotency với tin đặt đơn. */
    public function placed(OrderData $order): NotificationRequest
    {
        $exchange = $order->source === 'exchange';
        $items = $this->items->forOrder($order->id);

        return $this->request($order, $exchange ? 'exchange_placed' : 'order_placed', "order_placed:{$order->id}", [
            'items' => $items->text,
            'payment_note' => $exchange ? '' : $this->awaitingPayment($order),
            ...($exchange ? ['original_order_number' => $this->originalNumber($order)] : []),
        ], $items->images);
    }

    /** Lý do nhân viên ghi là nội bộ; chỉ nói khi đơn tự huỷ vì quá hạn thanh toán, việc khách không tự biết được. */
    public function cancelled(OrderData $order, ?string $reason = null): NotificationRequest
    {
        return $this->request($order, 'order_cancelled', "order_cancelled:{$order->id}", [
            'cancel_reason' => $reason === self::PAYMENT_TIMEOUT ? __('notification::messages.order_cancelled.payment_timeout', [], $this->locale($order)) : '',
        ]);
    }

    /**
     * Cửa hàng sửa đơn trước khi giao. Lý do nhân viên ghi là nội bộ nên không có trong tin.
     *
     * @param  int  $difference  tổng đơn tăng (dương) hoặc giảm (âm)
     */
    public function updated(OrderData $order, string $changeId, string $kind, int $difference): NotificationRequest
    {
        $items = $this->items->forOrder($order->id);

        return $this->request($order, 'order_updated', "order_updated:{$changeId}", [
            'change' => __("notification::messages.order_updated.changes.{$kind}", [], $this->locale($order)),
            ...$this->changeVariables($order, $items, $difference),
        ], $items->images);
    }

    /**
     * Hàng còn trong đơn và phần tiền tăng/giảm.
     *
     * @return array{items: string, total_note: string, payment_note: string}
     */
    private function changeVariables(OrderData $order, OrderItems $items, int $difference): array
    {
        $locale = $this->locale($order);
        $money = fn (int $amount): string => $this->money->format(Money::of($amount, $order->currencyCode), $locale);
        $text = fn (string $key, array $replace = []): string => __("notification::messages.order_updated.{$key}", $replace, $locale);

        return [
            'items' => $items->text,
            'total_note' => $difference === 0 ? '' : $text($difference > 0 ? 'total_increased' : 'total_decreased', ['amount' => $money(abs($difference))]),
            'payment_note' => match (true) {
                $order->dueOnDelivery > 0 => $text('due_on_delivery', ['amount' => $money($order->dueOnDelivery)]),
                // Phần giảm có thể mới chỉ trừ vào khoản thu thêm chưa thu, nên không khẳng định có tiền hoàn.
                $difference < 0 && in_array($order->paymentStatus, ['paid', 'partially_refunded'], true) => $text('refund'),
                default => '',
            },
        ];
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

    /**
     * Đơn nhiều kiện mà kiện này chưa phải kiện cuối: "đã giao một phần" thay cho "đã giao thành công", cùng khoá chống trùng.
     *
     * @param  list<ShipmentView>  $shipments  mọi vận đơn của đơn
     */
    public function shipment(OrderData $order, string $type, int $shipmentId, array $shipments): NotificationRequest
    {
        $key = "{$type}:{$shipmentId}";
        $shipment = array_find($shipments, fn (ShipmentView $candidate): bool => $candidate->id === $shipmentId);
        if ($shipment === null) {
            return $this->request($order, $type, $key);
        }

        $locale = $this->locale($order);
        $remaining = $this->remaining($order, $shipment, $shipments);
        $split = count(array_filter($shipments, fn (ShipmentView $candidate): bool => $candidate->status !== 'cancelled')) > 1 || $remaining['unshipped'];
        $items = $this->items->forShipment($order->id, $shipment);

        return $this->request($order, $type === 'shipment_delivered' && $remaining['undelivered'] ? 'shipment_part_delivered' : $type, $key, [
            'carrier' => $shipment->carrierLabel, 'tracking_number' => (string) $shipment->trackingNumber,
            'shipment_items' => $items->text,
            'package_note' => $split ? __('notification::messages.shipment.package', ['items' => $items->text], $locale) : '',
            'remaining_note' => $remaining['coming'] ? __('notification::messages.shipment.remaining', [], $locale) : '',
        ], $items->images);
    }

    /**
     * Hàng của đơn ngoài kiện này: còn món chưa tới tay khách, còn món sẽ giao tiếp (không tính kiện đã hoàn về), còn món
     * chưa có kiện.
     *
     * @param  list<ShipmentView>  $shipments
     * @return array{undelivered: bool, coming: bool, unshipped: bool}
     */
    private function remaining(OrderData $order, ShipmentView $current, array $shipments): array
    {
        $quantity = fn (callable $counts): int => array_sum(array_map(fn (ShipmentView $shipment): int => $counts($shipment) ? array_sum(array_column($shipment->lines, 'quantity')) : 0, $shipments));
        $ordered = array_sum(array_column($this->orders->lines($order->id), 'quantity'));
        $delivered = $quantity(fn (ShipmentView $shipment): bool => $shipment->id === $current->id || $shipment->status === 'delivered');
        $returned = $quantity(fn (ShipmentView $shipment): bool => $shipment->id !== $current->id && in_array($shipment->status, ['returning', 'returned'], true));

        return [
            'undelivered' => $delivered < $ordered,
            'coming' => $delivered + $returned < $ordered,
            'unshipped' => $quantity(fn (ShipmentView $shipment): bool => $shipment->status !== 'cancelled') < $ordered,
        ];
    }

    /** Hàng hoàn về đã bỏ khỏi đơn, phần đã giao là đơn cuối cùng. */
    public function settled(OrderData $order, string $settlementId, int $difference): NotificationRequest
    {
        $items = $this->items->forOrder($order->id);

        return $this->request($order, 'order_settled', "order_settled:{$settlementId}", $this->changeVariables($order, $items, $difference), $items->images);
    }

    /** Hướng dẫn khách tự trả tiền (tài khoản, nội dung chuyển khoản, hạn trả). Cổng online không có hướng dẫn thì chỉ để nhân viên chép. */
    public function paymentRequest(OrderData $order, PaymentView $payment): NotificationRequest
    {
        $locale = $this->locale($order);
        $text = fn (string $key, array $replace = []): string => __("notification::messages.payment_request.{$key}", $replace, $locale);
        $values = $payment->action->instructions ?? [];
        // Số tiền đã nằm trong câu mở đầu của mẫu.
        $lines = array_map(fn (string $key): string => $text($key, ['value' => (string) $values[$key]]),
            array_filter(['bank', 'account_number', 'account_name', 'transfer_content'], fn (string $key): bool => ($values[$key] ?? '') !== ''));

        return $this->request($order, 'payment_request', "payment_request:{$payment->publicId}", [
            'amount_due' => $this->amount($payment->amount, $payment->currencyCode, $locale),
            'payment_instructions' => implode("\n", $lines),
            'payment_deadline' => $this->paymentDeadline($payment, $locale),
        ]);
    }

    public function paymentReceived(OrderData $order, string $paymentKey, int $amount): NotificationRequest
    {
        return $this->request($order, 'payment_received', "payment_received:{$paymentKey}", ['paid_amount' => $this->amount($amount, $order->currencyCode, $this->locale($order))]);
    }

    public function refunded(OrderData $order, string $refundKey, int $amount): NotificationRequest
    {
        return $this->request($order, 'refund_completed', "refund_completed:{$refundKey}", ['refund_amount' => $this->amount($amount, $order->currencyCode, $this->locale($order))]);
    }

    /** Tin theo trạng thái hiện tại của yêu cầu đổi/trả; null khi trạng thái không báo khách. */
    public function returned(OrderData $order, ReturnView $return): ?NotificationRequest
    {
        // Hoàn tất có tiền hoàn thì khách nhận tin lúc tiền chuyển xong, đổi hàng thì nhận tin của đơn thay thế.
        $closedWithoutRefund = $return->status === 'resolved' && $return->resolution !== 'exchange' && $return->refundedAmount === 0;
        if (! $closedWithoutRefund && ! in_array($return->status, ['requested', 'approved', 'received', 'rejected'], true)) {
            return null;
        }
        $text = fn (string $key, string $value): string => $value === '' ? '' : __("notification::messages.return_updated.{$key}", ['value' => $value], $this->locale($order));

        $items = $this->items->forReturn($order->id, $return);

        return $this->request($order, "return_{$return->status}", "return_{$return->status}:{$return->id}", [
            'return_number' => $return->number,
            'return_items' => $items->text,
            'return_address' => $return->status === 'approved' ? $text('address', $this->returnAddress->forOrder($order->id)) : '',
            'reject_reason' => $return->status === 'rejected' ? $text('reject_reason', trim((string) (array_last($return->events)['note'] ?? ''))) : '',
        ], $items->images);
    }

    /** Đơn trả trước chưa có tiền: cửa hàng chưa chuẩn bị hàng, quá hạn thì đơn tự huỷ. */
    private function awaitingPayment(OrderData $order): string
    {
        $payment = $this->payments->latestForOrder($order->id);
        if ($payment === null || $payment->status !== 'pending' || $this->payments->collectsOnDelivery($payment->gatewayCode)) {
            return '';
        }
        $locale = $this->locale($order);

        return trim(__('notification::messages.order_placed.awaiting_payment', [], $locale).' '.$this->paymentDeadline($payment, $locale));
    }

    private function paymentDeadline(PaymentView $payment, string $locale): string
    {
        return $payment->expiresAt === null ? '' : __('notification::messages.payment_request.deadline', ['time' => (string) StoreClock::format($payment->expiresAt)], $locale);
    }

    private function amount(int $amount, string $currency, string $locale): string
    {
        return $this->money->format(Money::of($amount, $currency), $locale);
    }

    /**
     * @param  array<string, string>  $extra
     * @param  array<string, string>  $itemImages
     */
    private function request(OrderData $order, string $type, string $key, array $extra = [], array $itemImages = []): NotificationRequest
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
        ], itemImages: $itemImages);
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
