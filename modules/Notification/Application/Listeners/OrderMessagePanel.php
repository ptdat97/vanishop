<?php

declare(strict_types=1);

namespace Modules\Notification\Application\Listeners;

use Illuminate\Support\Facades\Gate;
use Modules\Fulfillment\Contracts\Data\ShipmentView;
use Modules\Fulfillment\Contracts\ShipmentReader;
use Modules\Notification\Application\NotificationService;
use Modules\Notification\Application\OrderMessages;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Contracts\Data\OrderPermissions;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Contracts\Payments;
use Modules\Returns\Contracts\Returns;

/**
 * Thẻ "Nhắn khách" trên trang đơn Admin (slot vani.admin.order.sidebar, L151): nhân viên chép tin đã điền sẵn rồi dán vào
 * ứng dụng nhắn tin. Nội dung là mẫu email đang bật của loại tin, chỉ hiện tin hợp với tình trạng đơn lúc này. Chép
 * không phải là gửi nên không ghi nhật ký gửi tin.
 */
final class OrderMessagePanel
{
    /** Sự kiện sửa đơn trong lịch sử => loại thay đổi của tin `order_updated`. */
    private const array CHANGES = [
        'shipping_fee_changed' => 'shipping_fee',
        'lines_added' => 'lines_added',
        'line_replaced' => 'line_replaced',
        'lines_cancelled' => 'lines_cancelled',
        'line_variant_changed' => 'line_variant_changed',
    ];

    /** Vận đơn còn ở kho. */
    private const array NOT_SHIPPED = ['pending_booking', 'booking_failed', 'created', 'cancelled'];

    public function __construct(
        private readonly OrderReader $orders,
        private readonly ShipmentReader $shipments,
        private readonly Payments $payments,
        private readonly Returns $returns,
        private readonly OrderMessages $messages,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @return array{title: string, rows: list<array{label: string, value: string}>, actions: list<array{key: string, label: string, copy: string}>}|null
     */
    public function __invoke(OrderDetail $detail): ?array
    {
        // Tin có tên khách; người không được xem liên hệ cũng không có chỗ để nhắn.
        $order = Gate::allows(OrderPermissions::CUSTOMER_CONTACTS) ? $this->orders->find($detail->id) : null;
        if ($order === null) {
            return null;
        }

        $actions = [];
        foreach ([...$this->returnRequests($order), ...$this->refundRequests($order), ...$this->requests($order, $detail)] as [$request, $suffix]) {
            $text = $this->notifications->text($request);
            if ($text !== null && $text !== '') {
                $actions[] = ['key' => "copy-{$request->key}", 'label' => __("notification::texts.order_message_panel.copy.{$request->type}").$suffix, 'copy' => $text];
            }
        }

        return $actions === [] ? null : [
            'title' => __('notification::texts.order_message_panel.title'),
            'rows' => [['label' => __(($order->recipient['email'] ?? '') === '' ? 'notification::texts.order_message_panel.no_email' : 'notification::texts.order_message_panel.hint'), 'value' => '']],
            'actions' => $actions,
        ];
    }

    /**
     * @return list<array{NotificationRequest, string}> tin => phần thêm vào nhãn nút (mã vận đơn khi có nhiều kiện)
     */
    private function requests(OrderData $order, OrderDetail $detail): array
    {
        if ($detail->orderStatus === 'cancelled') {
            $cancelled = array_find(array_reverse($detail->events), fn (array $event): bool => ($event['to'] ?? null) === 'cancelled');

            return [[$this->messages->cancelled($order, $cancelled['reason'] ?? null), '']];
        }

        $shipments = $this->shipments->forOrder($order->id);
        $shipped = array_values(array_filter($shipments, fn (ShipmentView $shipment): bool => ! in_array($shipment->status, self::NOT_SHIPPED, true)));
        if ($shipped !== []) {
            $requests = [];
            foreach ($shipped as $shipment) {
                // Đang phát hoặc phát chưa được vẫn là "đang trên đường giao"; hàng hoàn thì không có tin mẫu.
                $type = in_array($shipment->status, ['out_for_delivery', 'failed_attempt'], true) ? 'shipment_shipped' : OrderMessages::shipmentType($shipment->status);
                if ($type !== null) {
                    $requests[] = [$this->messages->shipment($order, $type, $shipment->id, $shipments), count($shipped) > 1 && $shipment->trackingNumber !== null ? " ({$shipment->trackingNumber})" : ''];
                }
            }

            return $requests;
        }
        if ($detail->orderStatus === 'completed') {
            return [];
        }

        $update = $this->lastUpdate($order, $detail);

        return [...$this->paymentRequests($order), ...($update === null ? [] : [[$update, '']]), [$this->messages->placed($order), '']];
    }

    /**
     * Đơn trả trước: còn chờ tiền thì tin nhắc kèm tài khoản nhận tiền, đã trả thì tin đã nhận tiền.
     *
     * @return list<array{NotificationRequest, string}>
     */
    private function paymentRequests(OrderData $order): array
    {
        $payment = $this->payments->latestForOrder($order->id);
        if ($payment === null || $this->payments->collectsOnDelivery($payment->gatewayCode)) {
            return [];
        }

        return match ($payment->status) {
            'pending' => [[$this->messages->paymentRequest($order, $payment), '']],
            'paid' => [[$this->messages->paymentReceived($order, $payment->publicId, $payment->amount), '']],
            default => [],
        };
    }

    /**
     * Khoản hoàn gần nhất đã chuyển xong.
     *
     * @return list<array{NotificationRequest, string}>
     */
    private function refundRequests(OrderData $order): array
    {
        $refund = array_last($this->payments->settlementsForOrder($order->id)['refunds']);

        return $refund === null ? [] : [[$this->messages->refunded($order, $refund['refund_id'], $refund['amount']), '']];
    }

    /**
     * Yêu cầu đổi/trả gần nhất, theo trạng thái lúc này.
     *
     * @return list<array{NotificationRequest, string}>
     */
    private function returnRequests(OrderData $order): array
    {
        $return = array_last($this->returns->forOrder($order->id));
        $request = $return === null ? null : $this->messages->returned($order, $return);

        return $request === null ? [] : [[$request, '']];
    }

    /** Tin cho lần sửa đơn gần nhất. */
    private function lastUpdate(OrderData $order, OrderDetail $detail): ?NotificationRequest
    {
        foreach (array_reverse($detail->events) as $event) {
            $kind = self::CHANGES[$event['type']] ?? null;
            if ($kind === null) {
                continue;
            }
            $data = (array) ($event['data'] ?? []);

            return $this->messages->updated($order, (string) ($data['change_id'] ?? $data['cancellation_id'] ?? ''), $kind, $kind === 'lines_cancelled'
                ? -(int) ($data['totals']['net'] ?? 0)
                : (int) ($data['to_total'] ?? 0) - (int) ($data['from_total'] ?? 0));
        }

        return null;
    }
}
