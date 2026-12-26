<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Support\Facades\App;
use Modules\Fulfillment\Contracts\Data\ShipmentView;
use Modules\Fulfillment\Contracts\ShipmentReader;
use Modules\Ordering\Contracts\CustomerOrders;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Payment\Contracts\Payments;
use Modules\Returns\Contracts\Data\ReturnView;
use Modules\Returns\Contracts\Returns;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreCurrency;

final class OrderPresenter
{
    public function __construct(
        private readonly MoneyFormatter $money,
        private readonly ShipmentReader $shipments,
        private readonly Returns $returns,
        private readonly Enrichment $enrichment,
        private readonly Payments $payments,
        private readonly PaymentPresenter $paymentPresenter,
        private readonly CustomerOrders $orders,
    ) {}

    /**
     * Chi tiết một đơn: {@see present()} + `payment` = khoản thanh toán mới nhất (IPN có thể đã về, khách có thể đã
     * thanh toán lại) hoặc null (0.5.157, G21). Danh sách đơn dùng present() (không truy vấn thanh toán từng đơn).
     *
     * @return array<string, mixed>
     */
    public function detail(OrderDetail $order): array
    {
        $payment = $this->payments->latestForOrder($order->id);

        return [...$this->present($order), 'payment' => $payment === null ? null : $this->paymentPresenter->present($payment)];
    }

    /**
     * Dòng danh sách đơn của trang tài khoản Blade (0.5.167): phép chiếu của {@see self::present()} — cùng số đơn,
     * trạng thái (`status.label`), tổng như `GET /me/orders` — kèm ngày đặt định dạng giờ cửa hàng.
     *
     * @return array{id: string, number: string, placed_at: mixed, placed_at_label: string, status: mixed, total: mixed}
     */
    public function summary(OrderDetail $order): array
    {
        $presented = $this->present($order);

        return [
            'id' => $presented['id'], 'number' => $presented['number'], 'placed_at' => $presented['placed_at'],
            'placed_at_label' => StoreClock::format($presented['placed_at']), 'status' => $presented['status']['label'] ?? null,
            'total' => $presented['total'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(OrderDetail $order): array
    {
        $money = fn (?int $amount): ?array => $amount === null ? null : $this->money->toArray(Money::of($amount, $order->currencyCode));

        return $this->enrichment->applyOne('order', [
            'id' => $order->publicId,
            'number' => $order->number,
            'status' => $order->customerStatus,
            'order_status' => $order->orderStatus,
            'payment_status' => $order->paymentStatus,
            'fulfillment_status' => $order->fulfillmentStatus,
            'payment_method' => $order->paymentMethod,
            // null: cổng đã tắt, hoặc đơn đổi hàng không qua cổng nào.
            'payment_method_label' => $this->payments->methodLabel($order->paymentMethod),
            'placed_at' => $order->placedAt,
            'can_cancel' => $order->cancellableByCustomer,
            // Lý do huỷ cho khách chọn khi `can_cancel` (0.5.166) — cùng danh sách ô chọn của trang đơn Blade.
            'cancellation_reasons' => $order->cancellableByCustomer ? $this->cancellationReasons() : [],
            'customer' => $order->customer,
            'shipping_address' => $order->shippingAddress,
            'shipping_method' => ['label' => $order->shippingMethod['label'] ?? null, 'fee' => $money((int) ($order->shippingMethod['fee'] ?? 0))],
            'lines' => array_map(fn (array $line): array => [
                'id' => $line['id'], 'variant_id' => $line['variant_id'] ?? null, 'sku' => $line['sku'], 'name' => $line['name'], 'variant_options' => $line['variant_options'], 'variant_label' => $line['variant_label'], 'image_url' => $line['image_url'],
                'quantity' => $line['quantity'], 'unit_price' => $money($line['unit_amount']), 'compare_at' => $money($line['compare_at_amount']),
                'discount' => $money($line['discount_amount']), 'total' => $money($line['total_amount']),
                'options' => $line['options'] ?? [],
                // Món của set chụp lúc đặt (ADR-059), số lượng của cả dòng; rỗng với SKU thường.
                'components' => $line['components'] ?? [],
            ], $order->lines),
            'adjustments' => array_map(fn (array $adjustment): array => ['type' => $adjustment['type'], 'code' => $adjustment['code'], 'label' => $adjustment['label'], 'amount' => $money($adjustment['amount'])], $order->adjustments),
            'subtotal' => $money($order->amounts['subtotal']),
            'discount' => $money($order->amounts['discount']),
            'shipping_fee' => $money($order->amounts['shipping']),
            // Phí dịch vụ (0.5.185): `order_line_id` null = phí cả đơn; số tiền đã trừ phần huỷ.
            'fees' => array_map(fn (array $fee): array => ['code' => $fee['code'], 'label' => $fee['label'], 'order_line_id' => $fee['order_line_id'], 'amount' => $money($fee['amount'])], $order->fees),
            'fees_total' => $money($order->amounts['fees'] ?? 0),
            'tax_included' => $money($order->amounts['tax']),
            // Đơn giao ra nước ngoài (ADR-061 §8): người nhận trả thuế nhập khẩu và phí hải quan, chưa nằm trong `total`.
            'import_duties_excluded' => $order->currencyCode !== StoreCurrency::code(),
            'total' => $money($order->amounts['total']),
            // Còn phải trả khi nhận hàng: cả đơn khi trả khi nhận hàng, phần thu thêm khi đơn đã trả trước rồi tăng tổng (L117); 0 = không.
            'due_on_delivery' => $money($order->amounts['due_on_delivery']),
            // Tầng giá (Phase 8): niêm yết, giảm giá bán, khuyến mãi tự động, mã giảm giá, giảm khác (đã trừ vào tổng).
            'pricing' => $order->pricing === [] ? null : [
                'list_amount' => $money($order->pricing['list_amount']), 'markdown' => $money($order->pricing['markdown']),
                'promotion_discount' => $money($order->pricing['promotion_discount']), 'voucher_discount' => $money($order->pricing['voucher_discount']),
                'other_discount' => $money($order->pricing['other_discount']),
                'vouchers' => array_values(array_filter(array_map(fn (array $promotion): ?string => $promotion['voucher'] ? $promotion['code'] : null, $order->pricing['promotions']))),
            ],
            'timeline' => array_map(fn (array $event): array => ['type' => $event['type'], 'to' => $event['to'], 'at' => $event['at']], $order->events),
            'shipments' => array_values(array_map(fn (ShipmentView $shipment): array => [
                'carrier' => $shipment->carrierLabel,
                'service' => $shipment->serviceCode,
                'tracking_number' => $shipment->trackingNumber,
                'status' => $shipment->status,
                'events' => $shipment->events,
            ], array_filter($this->shipments->forOrder($order->id), fn (ShipmentView $shipment): bool => $shipment->status !== 'cancelled'))),
            'returns' => array_map(fn (ReturnView $return): array => [
                'id' => $return->publicId, 'number' => $return->number, 'status' => $return->status,
                // Nhãn trạng thái theo ngôn ngữ request (0.5.165, G37) — cùng chữ trang đơn Blade.
                'status_label' => __('storefront::messages.return_statuses.'.$return->status), 'reason_code' => $return->reasonCode,
                'reason' => $this->returns->reasonLabel($return->reasonCode, App::getLocale()), 'resolution' => $return->resolution,
                'return_tracking_number' => $return->returnTrackingNumber,
                'attachments' => $return->attachments,
                // Khách còn gửi thêm ảnh được (chờ duyệt/đã duyệt, chưa đủ 5 ảnh) — L16.
                'can_add_photos' => $return->acceptsAttachments,
                'refund' => $money($return->refundedAmount ?? $return->refundAmount), 'created_at' => $return->createdAt,
                'lines' => array_map(fn (array $line): array => ['order_line_id' => $line['order_line_id'], 'name' => $line['name'], 'quantity' => $line['quantity']], $return->lines),
            ], $this->returns->forOrder($order->id)),
            'returnable' => $this->returnable($order->id),
            // Khách xác nhận đã nhận hàng (0.3.78): confirmed_at, returns_waived, can_confirm.
            'receipt' => $order->receipt,
        ]);
    }

    /**
     * @return list<array{code: string, label: string}>
     */
    private function cancellationReasons(): array
    {
        $reasons = [];
        foreach ($this->orders->cancellationReasons() as $code => $label) {
            $reasons[] = ['code' => (string) $code, 'label' => (string) $label];
        }

        return $reasons;
    }

    /**
     * Phần còn đổi/trả được: `lines` là map order_line_id → số lượng, luôn là object JSON kể cả khi rỗng.
     *
     * @return array{lines: object, deadline: ?string}
     */
    private function returnable(int $orderId): array
    {
        $returnable = $this->returns->returnable($orderId);

        return ['lines' => (object) $returnable['lines'], 'deadline' => $returnable['deadline']];
    }
}
