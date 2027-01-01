<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderTransitionRejected;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Ordering\Domain\DeliveryIssue;
use Modules\Ordering\Domain\FulfillmentStatus;
use Modules\Ordering\Domain\OrderStateMachine;
use Modules\Ordering\Domain\PaymentStatus;
use Modules\Ordering\Events\OrderCancellationRecorded;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Events\OrderCompleted;
use Modules\Ordering\Events\OrderConfirmed;
use Modules\Ordering\Events\OrderDelivered;
use Modules\Ordering\Events\OrderStatusOverridden;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Pricing\Contracts\PriceQuotas;
use Modules\Promotion\Contracts\PromotionEngine;
use Modules\Shared\Context\CurrentContext;

final class OrderTransitionService implements OrderTransitions
{
    public function __construct(
        private readonly CurrentContext $context,
        private readonly InventoryReservation $inventory,
        private readonly PromotionEngine $promotions,
        private readonly PriceQuotas $quotas,
    ) {}

    public function transition(int $orderId, OrderStatus $to, string $reason, string $source, ?string $reasonCode = null): bool
    {
        return DB::transaction(function () use ($orderId, $to, $reason, $source, $reasonCode): bool {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $from = $order->order_status;

            if ($from === $to) {
                return false;
            }
            if (! OrderStateMachine::can($from, $to)) {
                throw new OrderTransitionRejected($from, $to);
            }

            $order->update(['order_status' => $to, 'lock_version' => $order->lock_version + 1]);
            $this->record($order->id, 'status_changed', $from->value, $to->value, $reason, $source, $reasonCode);

            match ($to) {
                OrderStatus::Confirmed => event(new OrderConfirmed($order->id, $order->public_id, $reason)),
                OrderStatus::Cancelled => $this->recordCancellation($order, $reason, $source),
                OrderStatus::Completed => event(new OrderCompleted($order->id, $order->public_id, $order->number, $order->customer_id === null ? null : (int) $order->customer_id, (int) $order->total_amount, (string) $order->currency_code)),
                default => null,
            };

            return true;
        }, attempts: 3);
    }

    private function recordCancellation(Order $order, string $reason, string $source): void
    {
        $cancellation = new OrderCancelled($order->id, $order->public_id, (string) $order->reservation_key, $reason, $source);
        $this->inventory->release($cancellation->reservationKey, "order_cancelled:{$reason}");
        $this->promotions->revertUsage($order->id);
        $this->quotas->revert($order->id);
        event(new OrderCancellationRecorded($cancellation));
        event($cancellation);
    }

    /**
     * Đổi trạng thái ngoài trình tự (0.3.99) — chỉ OrderStatusChanger gọi (nhân viên có quyền `orders.override_status`).
     * Ghi sự kiện `status_overridden`; phát `OrderStatusOverridden` + event của trạng thái đích: đi qua "đã xác nhận" (tới
     * đang xử lý) → `OrderConfirmed` để Fulfillment tạo vận đơn như thường; tới hoàn tất → `OrderCompleted`.
     */
    public function force(int $orderId, OrderStatus $to, string $reason, string $source, ?string $reasonCode = null): bool
    {
        return DB::transaction(function () use ($orderId, $to, $reason, $source, $reasonCode): bool {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $from = $order->order_status;
            if ($from === $to) {
                return false;
            }
            if (! OrderStateMachine::canForce($from, $to)) {
                throw new OrderTransitionRejected($from, $to);
            }

            $order->update(['order_status' => $to, 'lock_version' => $order->lock_version + 1]);
            $this->record($order->id, 'status_overridden', $from->value, $to->value, $reason, $source, $reasonCode);
            event(new OrderStatusOverridden($order->id, $order->public_id, (string) $order->reservation_key, $from->value, $to->value, $reason));
            match ($to) {
                OrderStatus::Confirmed, OrderStatus::Processing => event(new OrderConfirmed($order->id, $order->public_id, $reason)),
                OrderStatus::Completed => event(new OrderCompleted($order->id, $order->public_id, $order->number, $order->customer_id === null ? null : (int) $order->customer_id, (int) $order->total_amount, (string) $order->currency_code)),
                default => null,
            };

            return true;
        }, attempts: 3);
    }

    public function can(int $orderId, OrderStatus $to): bool
    {
        $status = Order::query()->whereKey($orderId)->value('order_status');

        return $status !== null && OrderStateMachine::can($status instanceof OrderStatus ? $status : OrderStatus::from((string) $status), $to);
    }

    public function setPaymentStatus(int $orderId, string $paymentStatus, string $reason, string $source): void
    {
        if (! PaymentStatus::isValid($paymentStatus)) {
            throw new InvalidArgumentException("payment_status [{$paymentStatus}] không hợp lệ.");
        }

        DB::transaction(function () use ($orderId, $paymentStatus, $reason, $source): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if ($order->payment_status === $paymentStatus) {
                return;
            }

            $from = $order->payment_status;
            $order->update(['payment_status' => $paymentStatus, 'lock_version' => $order->lock_version + 1]);
            $this->record($order->id, 'payment_status_changed', $from, $paymentStatus, $reason, $source);
        }, attempts: 3);
    }

    public function setPaymentMethod(int $orderId, string $paymentMethod, string $reason, string $source): void
    {
        DB::transaction(function () use ($orderId, $paymentMethod, $reason, $source): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if ($order->payment_method === $paymentMethod) {
                return;
            }

            $from = $order->payment_method;
            $order->update(['payment_method' => $paymentMethod, 'lock_version' => $order->lock_version + 1]);
            $this->record($order->id, 'payment_method_changed', $from, $paymentMethod, $reason, $source);
        }, attempts: 3);
    }

    public function setSupplementDue(int $orderId, int $amount): void
    {
        if ($amount < 0) {
            throw new InvalidArgumentException('Số phải thu thêm không được âm.');
        }

        DB::transaction(function () use ($orderId, $amount): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if ($order->supplement_due_amount !== $amount) {
                $order->update(['supplement_due_amount' => $amount, 'lock_version' => $order->lock_version + 1]);
            }
        }, attempts: 3);
    }

    public function setFulfillmentStatus(int $orderId, string $fulfillmentStatus, string $reason, string $source): void
    {
        if (! in_array($fulfillmentStatus, FulfillmentStatus::VALUES, true)) {
            throw new InvalidArgumentException("fulfillment_status [{$fulfillmentStatus}] không hợp lệ.");
        }

        DB::transaction(function () use ($orderId, $fulfillmentStatus, $reason, $source): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if ($order->fulfillment_status === $fulfillmentStatus) {
                return;
            }

            $from = (string) $order->fulfillment_status;
            $order->update(['fulfillment_status' => $fulfillmentStatus, 'lock_version' => $order->lock_version + 1]);
            $this->record($order->id, 'fulfillment_status_changed', $from, $fulfillmentStatus, $reason, $source);
            if ($fulfillmentStatus === 'delivered') {
                event(new OrderDelivered($order->id, $order->public_id, $order->number, $source));
            }
        }, attempts: 3);
    }

    public function setDeliveryIssue(int $orderId, ?string $deliveryIssue, string $reason, string $source): void
    {
        if ($deliveryIssue !== null && ! in_array($deliveryIssue, DeliveryIssue::VALUES, true)) {
            throw new InvalidArgumentException("delivery_issue [{$deliveryIssue}] không hợp lệ.");
        }

        DB::transaction(function () use ($orderId, $deliveryIssue, $reason, $source): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if ($order->delivery_issue === $deliveryIssue) {
                return;
            }

            $from = $order->delivery_issue;
            $order->update(['delivery_issue' => $deliveryIssue, 'lock_version' => $order->lock_version + 1]);
            $this->record($order->id, 'delivery_issue_changed', $from, $deliveryIssue, $reason, $source);
        }, attempts: 3);
    }

    public function setReturnStatus(int $orderId, string $returnStatus, string $reason, string $source): void
    {
        if (! in_array($returnStatus, ['none', 'requested', 'in_progress', 'partially_returned', 'returned'], true)) {
            throw new InvalidArgumentException("return_status [{$returnStatus}] không hợp lệ.");
        }

        DB::transaction(function () use ($orderId, $returnStatus, $reason, $source): void {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            if ($order->return_status === $returnStatus) {
                return;
            }

            $from = (string) $order->return_status;
            $order->update(['return_status' => $returnStatus, 'lock_version' => $order->lock_version + 1]);
            $this->record($order->id, 'return_status_changed', $from, $returnStatus, $reason, $source);
        }, attempts: 3);
    }

    public function lock(int $orderId): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('OrderTransitions::lock phải chạy trong transaction.');
        }

        Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
    }

    private function record(int $orderId, string $type, ?string $from, ?string $to, string $reason, string $source, ?string $reasonCode = null): void
    {
        $actor = $this->context->has() ? $this->context->actor() : null;

        DB::table('order_events')->insert([
            'order_id' => $orderId, 'type' => $type, 'from_status' => $from, 'to_status' => $to, 'reason' => $reason,
            'actor_type' => $actor?->type->value, 'actor_id' => $actor?->id, 'source' => $source,
            'correlation_id' => Context::get('correlation_id'), 'data' => $reasonCode === null ? null : json_encode(['reason_code' => $reasonCode], JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}
