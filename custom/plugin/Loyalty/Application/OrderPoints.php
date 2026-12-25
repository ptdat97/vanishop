<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Modules\Checkout\Events\OrderPlacing;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Events\OrderAmountChanged;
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
        // Tiền dòng của event gồm cả phí kèm dòng; so với đơn giá phải dùng số không có phí.
        $recorded = array_column($this->orders->cancellations($event->orderId), 'lines', 'cancellation_id');
        $this->takeBackLines($event->orderId, $event->cancellationId, array_sum(array_column($event->lines, 'amount')), $recorded[$event->cancellationId] ?? $event->lines);
    }

    public function amountChanged(OrderAmountChanged $event): void
    {
        if (! $event->changesLines()) {
            return;
        }
        $this->earnMore($event->orderId);
        foreach ($this->orders->replacements($event->orderId) as $replacement) {
            if ($replacement['change_id'] === $event->changeId) {
                $this->takeBackReplacement($event->orderId, $replacement);
            }
        }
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

    /**
     * Hàng thêm vào đơn sau khi đặt, gồm cả mẫu mới khi đổi mẫu. Tiền hàng đã mua = dòng hiện tại + phần đã huỷ hoặc đổi đi −
     * khuyến mãi thu hồi, nên không phụ thuộc thứ tự chạy với listener huỷ một phần.
     */
    public function earnMore(int $orderId): bool
    {
        $purchased = $this->base($orderId);
        foreach ($this->orders->cancellations($orderId) as $cancellation) {
            $purchased += array_sum(array_column($cancellation['lines'], 'amount')) - $cancellation['promotion_clawback'];
        }
        foreach ($this->orders->replacements($orderId) as $replacement) {
            $purchased += $replacement['amount'] - $replacement['promotion_clawback'];
        }

        return $this->ledger->earnMore($orderId, $purchased);
    }

    /**
     * Phần hàng đổi sang mẫu khác: thu hồi điểm tích của phần đó (trừ ưu đãi bị thu hồi, vì khách trả thêm khoản ấy cho hàng còn
     * lại) và trả lại điểm đã dùng cho nó. Mẫu mới tích điểm ở {@see earnMore()}, gọi trước.
     *
     * @param  array{change_id: string, order_line_id: int, quantity: int, amount: int, promotion_clawback: int, ...}  $replacement
     */
    public function takeBackReplacement(int $orderId, array $replacement): bool
    {
        return $this->takeBack($orderId, "replacement:{$replacement['change_id']}", $replacement['amount'] - $replacement['promotion_clawback'], $this->discounted($orderId, [$replacement], 'amount'));
    }

    /**
     * @param  int  $amount  tiền của phần huỷ, gồm phí kèm dòng
     * @param  list<array{order_line_id: int, variant_id: int, quantity: int, amount: int}>  $lines
     */
    public function takeBackLines(int $orderId, string $cancellationId, int $amount, array $lines): bool
    {
        return $this->takeBack($orderId, "cancellation:{$cancellationId}", $amount, $this->discounted($orderId, $lines, 'amount'));
    }

    /**
     * @param  list<array{order_line_id: int, quantity: int, refund_amount: int}>  $lines
     */
    public function takeBackReturn(int $orderId, int $returnId, int $refundedAmount, array $lines): bool
    {
        $total = array_sum(array_map(fn (array $line): int => (int) $line['refund_amount'], $lines));
        $amount = $lines === [] ? $refundedAmount : min($total, max($refundedAmount, 0));

        return $amount > 0 && $this->takeBack($orderId, "return:{$returnId}", $amount, $lines === [] ? $amount : min($amount, $this->discounted($orderId, $lines, 'refund_amount')));
    }

    /**
     * Phần tiền của các dòng có giảm giá. Điểm đã dùng trừ vào các dòng lúc đặt; hàng mua thêm sau đó không được giảm, nên huỷ
     * hay trả hàng đó không trả lại điểm.
     *
     * @param  list<array<string, mixed>>  $lines  có `order_line_id`, `quantity` và số tiền ở `$key`
     */
    private function discounted(int $orderId, array $lines, string $key): int
    {
        $ordered = array_column($this->orders->lines($orderId), null, 'id');
        $amount = 0;
        foreach ($lines as $line) {
            $orderLine = $ordered[(int) $line['order_line_id']] ?? null;
            // Dòng đã huỷ hết không còn giảm giá: so tiền phần huỷ với đơn giá.
            if ($orderLine === null || $orderLine->discountAmount > 0 || (int) $line[$key] < $orderLine->unitAmount * (int) $line['quantity']) {
                $amount += (int) $line[$key];
            }
        }

        return $amount;
    }

    /** Thu hồi điểm tích theo `$amount` và trả lại điểm đã dùng theo `$redeemedAmount` của phần đơn bị huỷ/trả (null = cả đơn). */
    private function takeBack(int $orderId, string $reference, ?int $amount, ?int $redeemedAmount = null): bool
    {
        $reverted = $this->ledger->revert($orderId, $reference, $amount);
        $refunded = $this->ledger->refundRedeemed($orderId, $reference, $redeemedAmount);

        return $reverted > 0 || $refunded > 0;
    }
}
