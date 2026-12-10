<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Events\OrderCompleted;
use Modules\Ordering\Events\OrderLinesCancelled;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Returns\Events\ReturnResolved;
use Plugin\Loyalty\Domain\Points;

/**
 * Điểm theo vòng đời đơn (spec §3, §4, D6). Listener chạy sau commit; mỗi thao tác chống trùng trong sổ.
 */
final class OrderPoints
{
    public function __construct(
        private readonly OrderReader $orders,
        private readonly Ledger $ledger,
        private readonly Tiers $tiers,
        private readonly LoyaltySettings $settings,
    ) {}

    /** Cơ sở tính điểm (D2): Σ thành tiền dòng sau mọi giảm giá; không gồm phí giao, phí khác. */
    public function base(int $orderId): int
    {
        return array_sum(array_map(fn (OrderLineData $line): int => max(0, $line->totalAmount), $this->orders->lines($orderId)));
    }

    public function placed(OrderPlaced $event): void
    {
        $order = $this->orders->find($event->orderId);
        // Đơn thay thế của đổi hàng không tích thêm (spec §3).
        if ($order === null || $order->customerId === null || $order->parentOrderId !== null) {
            return;
        }
        $tier = $this->tiers->of($order->customerId);
        $base = $this->base($order->id);
        $points = $this->estimate($order);
        $this->ledger->earn($order->customerId, $order->id, $points, $base, $tier?->code, ['multiplier_bp' => $tier->earn_multiplier_bp ?? 10_000]);
    }

    /** Điểm đơn được tích theo hạng hiện tại của khách (0: không gắn khách, đơn thay thế của đổi hàng). */
    public function estimate(OrderData $order): int
    {
        if ($order->customerId === null || $order->parentOrderId !== null) {
            return 0;
        }

        return Points::earn($this->base($order->id), $this->settings->earnUnit(), $this->tiers->of($order->customerId)->earn_multiplier_bp ?? 10_000);
    }

    public function completed(OrderCompleted $event): void
    {
        $released = $this->ledger->release($event->orderId);
        if ($released !== null) {
            $this->tiers->evaluate($released['customer_id']);
        }
    }

    public function cancelled(OrderCancelled $event): void
    {
        $this->ledger->revert($event->orderId, 'cancel', null);
        $this->ledger->refundRedeemed($event->orderId, 'cancel', null);
    }

    public function linesCancelled(OrderLinesCancelled $event): void
    {
        $amount = array_sum(array_map(fn (array $line): int => (int) $line['amount'], $event->lines));
        $this->ledger->revert($event->orderId, "cancellation:{$event->cancellationId}", $amount);
        $this->ledger->refundRedeemed($event->orderId, "cancellation:{$event->cancellationId}", $amount);
    }

    public function returnResolved(ReturnResolved $event): void
    {
        $lines = array_sum(array_map(fn (array $line): int => (int) $line['refund_amount'], $event->lines));
        $amount = $event->lines === [] ? $event->refundedAmount : min($lines, max($event->refundedAmount, 0));
        if ($amount <= 0) {
            return;
        }
        $this->ledger->revert($event->orderId, "return:{$event->returnId}", $amount);
        $this->ledger->refundRedeemed($event->orderId, "return:{$event->returnId}", $amount);
    }
}
