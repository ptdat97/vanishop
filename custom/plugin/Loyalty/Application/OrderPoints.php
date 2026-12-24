<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Modules\Checkout\Events\OrderPlacing;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Events\OrderCompleted;
use Modules\Ordering\Events\OrderLinesCancelled;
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

    /** Trong transaction đặt hàng: lỗi ở đây làm đơn rollback, không gọi mạng. */
    public function placed(OrderPlacing $event): void
    {
        $order = $this->orders->find($event->order->id);
        // Đơn thay thế của đổi hàng không tích thêm (spec §3); điểm tính theo tiền tệ của cửa hàng (ADR-061 §9).
        if ($order === null || $order->customerId === null || $order->parentOrderId !== null || $order->currencyCode !== config('vanishop.currency')) {
            return;
        }
        $tier = $this->tiers->of($order->customerId);
        $base = $this->base($order->id);
        $multiplier = $tier->earn_multiplier_bp ?? 10_000;
        $points = Points::earn($base, $this->settings->earnUnit(), $multiplier);
        $this->ledger->earn($order->customerId, $order->id, $points, $base, $tier?->code, ['multiplier_bp' => $multiplier]);
    }

    public function completed(OrderCompleted $event): void
    {
        $this->complete($event->orderId);
    }

    public function cancelled(OrderCancelled $event): void
    {
        $this->cancel($event->orderId);
    }

    public function linesCancelled(OrderLinesCancelled $event): void
    {
        $this->takeBackLines($event->orderId, $event->cancellationId, array_sum(array_map(fn (array $line): int => (int) $line['amount'], $event->lines)));
    }

    public function returnResolved(ReturnResolved $event): void
    {
        $this->takeBackReturn($event->orderId, $event->returnId, $event->refundedAmount, $event->lines);
    }

    /*
    | Thao tác dùng chung cho listener và `MissedEvents` (bù khi mất event): chạy lại không ghi lần hai, trả true khi sổ có dòng mới.
    */

    public function complete(int $orderId): bool
    {
        $released = $this->ledger->release($orderId);
        if ($released === null) {
            return false;
        }
        $this->tiers->evaluate($released['customer_id']);

        return true;
    }

    public function cancel(int $orderId): bool
    {
        return $this->takeBack($orderId, 'cancel', null);
    }

    public function takeBackLines(int $orderId, string $cancellationId, int $amount): bool
    {
        return $this->takeBack($orderId, "cancellation:{$cancellationId}", $amount);
    }

    /**
     * @param  list<array{order_line_id: int, quantity: int, refund_amount: int}>  $lines
     */
    public function takeBackReturn(int $orderId, int $returnId, int $refundedAmount, array $lines): bool
    {
        $total = array_sum(array_map(fn (array $line): int => (int) $line['refund_amount'], $lines));
        $amount = $lines === [] ? $refundedAmount : min($total, max($refundedAmount, 0));

        return $amount > 0 && $this->takeBack($orderId, "return:{$returnId}", $amount);
    }

    /** Thu hồi điểm tích và trả lại điểm đã dùng của phần đơn bị huỷ/trả (`amount` null = cả đơn). */
    private function takeBack(int $orderId, string $reference, ?int $amount): bool
    {
        $reverted = $this->ledger->revert($orderId, $reference, $amount);
        $refunded = $this->ledger->refundRedeemed($orderId, $reference, $amount);

        return $reverted > 0 || $refunded > 0;
    }
}
