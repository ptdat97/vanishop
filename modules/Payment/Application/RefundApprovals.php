<?php

declare(strict_types=1);

namespace Modules\Payment\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Modules\Identity\Contracts\StaffNames;
use Modules\Payment\Domain\RefundStatus;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\Refund;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Support\StoreClock;

/** Yêu cầu hoàn chờ duyệt cho màn Admin (trang Thanh toán, thẻ Thanh toán của đơn, Việc cần làm). */
final class RefundApprovals
{
    public function __construct(
        private readonly StaffNames $staff,
        private readonly RefundService $refunds,
    ) {}

    public function count(): int
    {
        return Refund::query()->where('status', RefundStatus::PendingApproval->value)->count();
    }

    /**
     * `own`: người đang xem là người tạo và cửa hàng đang bật hoàn hai bước, nên không tự duyệt được.
     *
     * @return list<array{id: int, order_id: int, amount: int, currency: string, reason: string, requested_by: string|null, created_at: string|null, own: bool}>
     */
    public function pending(?int $orderId = null): array
    {
        $refunds = Refund::query()->where('status', RefundStatus::PendingApproval->value)
            ->when($orderId !== null, fn (Builder $query) => $query->whereIn('payment_id', Payment::query()->select('id')->where('order_id', $orderId)))
            ->orderBy('id')->get();
        if ($refunds->isEmpty()) {
            return [];
        }
        $payments = Payment::query()->whereKey($refunds->pluck('payment_id')->unique()->all())->get()->keyBy('id');
        $names = $this->staff->names($refunds->where('requested_by_type', ActorType::Staff->value)->pluck('requested_by_id')->unique()->values()->all());

        return $refunds->map(fn (Refund $refund): array => [
            'id' => $refund->id,
            'order_id' => $payments[$refund->payment_id]->order_id,
            'amount' => $refund->amount,
            'currency' => $payments[$refund->payment_id]->currency_code,
            'reason' => PaymentLabels::refundReason($refund->reason),
            'requested_by' => $refund->requested_by_type === ActorType::Staff->value ? ($names[$refund->requested_by_id] ?? null) : null,
            'created_at' => StoreClock::format($refund->created_at),
            'own' => $this->refunds->requiresOtherApprover($refund),
        ])->values()->all();
    }
}
