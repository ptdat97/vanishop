<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Ordering\Contracts\OrderActionRejected;
use Modules\Ordering\Events\OrderAmountChanged;
use Modules\Ordering\Events\OrderAmountChangeRecorded;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\CurrentContext;

/**
 * Phần chung của mọi lần sửa đơn làm tổng đổi (L117): khoá đơn, hỏi khách khi tổng tăng, rồi ghi điều chỉnh, lịch sử, audit
 * và báo Payment, Fulfillment trong cùng transaction.
 */
final class AmountChangeRecorder
{
    public function __construct(private readonly CurrentContext $context, private readonly AuditLogger $audit) {}

    /** Khoá đơn để sửa; phải ở trong transaction. */
    public function lock(int $orderId, int $expectedLockVersion): Order
    {
        $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
        if ($order->lock_version !== $expectedLockVersion) {
            throw OrderActionRejected::stale();
        }

        return $order;
    }

    public function requireAgreement(int $fromTotal, int $toTotal, bool $customerAgreed): void
    {
        if ($toTotal > $fromTotal && ! $customerAgreed) {
            throw OrderActionRejected::customerAgreementRequired();
        }
    }

    /**
     * Gọi sau khi đơn đã mang số mới.
     *
     * @param  OrderAmountChanged::*  $kind
     * @param  string  $event  loại trong `order_events`
     * @param  array{type: string, label: string, amount: int, meta: array<string, mixed>}  $adjustment
     * @param  array<string, mixed>  $data  thêm vào lịch sử đơn và audit
     */
    public function record(Order $order, string $changeId, string $kind, string $event, int $fromTotal, string $reason, array $adjustment, array $data): void
    {
        $toTotal = $order->total_amount;
        DB::table('order_adjustments')->insert([
            'order_id' => $order->id, 'type' => $adjustment['type'], 'source' => 'core', 'code' => $changeId, 'label' => $adjustment['label'], 'amount' => $adjustment['amount'],
            'meta' => json_encode([...$adjustment['meta'], 'reason' => $reason], JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $data = [
            'change_id' => $changeId, ...$data, 'from_total' => $fromTotal, 'to_total' => $toTotal,
            'customer_agreed' => $toTotal > $fromTotal, 'currency' => $order->currency_code,
        ];
        $actor = $this->context->has() ? $this->context->actor() : null;
        DB::table('order_events')->insert([
            'order_id' => $order->id, 'type' => $event, 'from_status' => null, 'to_status' => null, 'reason' => $reason,
            'actor_type' => $actor?->type->value, 'actor_id' => $actor?->id, 'source' => 'staff', 'correlation_id' => Context::get('correlation_id'),
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'created_at' => now(),
        ]);
        $this->audit->record("order.{$event}", 'order', $order->id, ['reason' => $reason, ...$data]);

        $change = new OrderAmountChanged($order->id, $order->public_id, $changeId, $kind, $fromTotal, $toTotal, $reason, 'staff');
        event(new OrderAmountChangeRecorded($change));
        event($change);
    }
}
