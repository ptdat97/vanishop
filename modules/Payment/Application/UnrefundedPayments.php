<?php

declare(strict_types=1);

namespace Modules\Payment\Application;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Contracts\Reconciliations;
use Modules\Payment\Domain\PaymentStatus;
use Modules\Payment\Domain\RefundRules;
use Modules\Payment\Persistence\Models\Payment;

/**
 * Lưới an toàn cho tiền phải trả lại khách (mọi cổng, kể cả chuyển khoản và COD): đơn đã huỷ mà còn giữ tiền, hoặc đơn
 * thu hai lượt mà lượt sau chưa hoàn. Lệnh hoàn vốn được ghi cùng transaction với việc thu/huỷ (PaymentSettlement), nên
 * dòng ở đây là lỗi cần người xem: chỉ đưa vào "Đối soát lệch", không tự hoàn.
 */
final class UnrefundedPayments
{
    private const array COLLECTED = [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded];

    public function __construct(
        private readonly OrderReader $orders,
        private readonly PaymentRecords $records,
        private readonly Reconciliations $reconciliations,
    ) {}

    /** Quét khoản đã thu cập nhật từ `$from`; trả số dòng lệch mới. */
    public function report(CarbonImmutable $from): int
    {
        $found = 0;
        Payment::query()->whereIn('status', self::COLLECTED)->whereColumn('refunded_amount', '<', 'amount')->where('updated_at', '>=', $from)
            ->chunkById(200, function (Collection $batch) use (&$found): void {
                $orderIds = $batch->pluck('order_id')->unique()->values()->all();
                $collectedTwice = Payment::query()->whereIn('order_id', $orderIds)->whereIn('status', self::COLLECTED)
                    ->groupBy('order_id')->havingRaw('count(*) > 1')->pluck('order_id')->all();
                foreach ($orderIds as $orderId) {
                    if (in_array($orderId, $collectedTwice, true) || $this->cancelled($orderId)) {
                        $found += $this->reportOrder($orderId);
                    }
                }
            });

        if ($found > 0) {
            Log::warning('Còn giữ tiền phải trả lại khách — xem "Đối soát lệch".', ['issues' => $found]);
        }

        return $found;
    }

    /**
     * Kiểm lại trong khoá các khoản của đơn: việc thu hoặc huỷ đang chạy dở đã ghi xong lệnh hoàn thì không báo nhầm.
     */
    private function reportOrder(int $orderId): int
    {
        return DB::transaction(function () use ($orderId): int {
            $held = $this->records->lockOrderPayments($orderId)
                ->filter(fn (Payment $payment): bool => $payment->status->hasCollected() && RefundRules::refundable($payment->amount, $payment->refunded_amount) > 0)
                ->sortBy([['paid_at', 'asc'], ['id', 'asc']])->values();
            $cancelled = $this->cancelled($orderId);
            $note = __($cancelled ? 'payment::texts.unrefunded_payments.order_cancelled' : 'payment::texts.unrefunded_payments.collected_twice');

            // Đơn còn hiệu lực: lượt thu đầu là tiền của đơn, chỉ các lượt sau phải trả lại; khoản thu thêm khi giao (L117) cũng
            // là tiền của đơn.
            return ($cancelled ? $held : $held->reject(fn (Payment $payment): bool => $payment->isSupplement())->values()->slice(1))
                ->filter(fn (Payment $payment): bool => $this->reconciliations->record('payment', "unrefunded:{$payment->public_id}", false,
                    $orderId, $payment->id, 0, RefundRules::refundable($payment->amount, $payment->refunded_amount), $note))
                ->count();
        }, attempts: 3);
    }

    private function cancelled(int $orderId): bool
    {
        return $this->orders->find($orderId)?->status === OrderStatus::Cancelled;
    }
}
