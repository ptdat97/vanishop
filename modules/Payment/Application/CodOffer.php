<?php

declare(strict_types=1);

namespace Modules\Payment\Application;

use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Contracts\Data\PaymentContext;
use Modules\Payment\Contracts\PaymentGateway;
use Modules\Payment\Domain\PaymentStatus;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Domain\Money\Money;

/**
 * Khách đổi đơn chuyển khoản chưa trả sang trả khi nhận hàng (docs/10-payment/payment.md §4.1): điều kiện và cổng nhận. Nút
 * trên trang đơn và lệnh đổi dùng chung để không lệch nhau.
 */
final class CodOffer
{
    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly OrderReader $orders,
        private readonly ShippingAddresses $addresses,
    ) {}

    /** Đơn còn chờ và khoản này là chuyển khoản xác nhận tay chưa trả (chưa xét hạn). */
    public function awaitsTransfer(Payment $payment, OrderData $order): bool
    {
        return $order->status === OrderStatus::Pending
            && $payment->status === PaymentStatus::Pending
            && ! $payment->isSupplement()
            && ($this->gateways->get($payment->gateway_code)?->capabilities()->manualConfirmation ?? false);
    }

    /**
     * Cổng thu khi giao nhận được đơn này, xét như lúc đặt (số tiền, nơi giao, phương thức giao). Không gọi filter
     * `vani.checkout.payment_methods`: filter cần `Totals` của checkout, đơn đã đặt thì không còn.
     */
    public function gatewayFor(Payment $payment, OrderData $order): ?PaymentGateway
    {
        $address = $order->shippingAddress;
        $text = fn (string $key): ?string => trim((string) ($address[$key] ?? '')) ?: null;
        $context = new PaymentContext(
            amount: Money::of($payment->amount, $payment->currency_code),
            regionCode: $text('region_code'),
            cityCode: $text('city_code'),
            shippingMethod: $order->shippingMethod['code'] ?? null,
            shippingSource: $order->shippingMethod['source'] ?? null,
            itemCount: array_sum(array_map(fn (OrderLineData $line): int => $line->quantity, $this->orders->lines($order->id))),
            channel: $order->source,
            countryCode: $this->addresses->country($address),
        );

        return array_find($this->gateways->available($context), fn (PaymentGateway $gateway): bool => $gateway->capabilities()->collectsOnDelivery);
    }

    /** Hiện nút cho khách. */
    public function open(Payment $payment, ?OrderData $order): bool
    {
        return $order !== null && $this->awaitsTransfer($payment, $order)
            && ($payment->expires_at === null || $payment->expires_at->isFuture())
            && $this->gatewayFor($payment, $order) !== null;
    }
}
