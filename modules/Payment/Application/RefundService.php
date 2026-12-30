<?php

declare(strict_types=1);

namespace Modules\Payment\Application;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Facades\Hook;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Payment\Contracts\Data\PayoutResult;
use Modules\Payment\Contracts\Data\RefundData;
use Modules\Payment\Contracts\Data\RefundOutcome;
use Modules\Payment\Contracts\Data\RefundResult;
use Modules\Payment\Contracts\PaymentRejected;
use Modules\Payment\Contracts\Reconciliations;
use Modules\Payment\Contracts\RefundPayout;
use Modules\Payment\Contracts\RefundsPayments;
use Modules\Payment\Contracts\TracksRefunds;
use Modules\Payment\Domain\CodRules;
use Modules\Payment\Domain\PaymentStatus;
use Modules\Payment\Domain\RefundDecision;
use Modules\Payment\Domain\RefundRules;
use Modules\Payment\Domain\RefundStatus;
use Modules\Payment\Events\RefundAwaitingPayout;
use Modules\Payment\Events\RefundCompleted;
use Modules\Payment\Events\RefundCreated;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\Refund;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\ExternalCallInTransaction;
use Modules\Shared\Support\ExternalCalls;
use Throwable;

/**
 * Hoàn tiền (docs/10-payment/payment.md §3): quyết định theo `RefundRules` của Domain (không vượt số đã thu, chỉ khoản đang
 * giữ tiền); hoàn qua cổng sau commit, không được thì chờ nhân viên hoặc kênh chuyển trả của plugin (EP v3 X5).
 */
final class RefundService
{
    /** Hoàn tiền hai bước (Admin → Cài đặt): khoản hoàn do người tạo phải được người khác duyệt. */
    public const string APPROVAL_SETTING = 'payment.refund_approval';

    /** Lý do hoàn lượt thu trùng: đơn đã được trả bằng lượt khác. */
    public const string DUPLICATE = 'duplicate_payment';

    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly OrderReader $orders,
        private readonly OrderTransitions $transitions,
        private readonly AuditLogger $audit,
        private readonly CurrentContext $context,
        private readonly Extensions $extensions,
        private readonly PaymentRecords $records,
        private readonly Settings $settings,
        private readonly Reconciliations $reconciliations,
    ) {}

    public function approvalRequired(): bool
    {
        return (bool) $this->settings->get('core', self::APPROVAL_SETTING);
    }

    /**
     * Hoàn tiền do nhân viên tạo. Hook chặn `vani.payment.before_refund` (EP v3 X2) — hoàn tự động khi huỷ đơn/IPN muộn
     * không qua hook này.
     *
     * @param  bool  $approval  chờ duyệt trước khi hoàn
     * @param  bool  $owed  {@see Refund::$owed}
     */
    public function refund(int $paymentId, Money $amount, string $reason, string $idempotencyKey, bool $approval = false, bool $owed = false): void
    {
        $payment = Payment::query()->findOrFail($paymentId);
        $blocked = array_values(array_filter(Hook::collect('vani.payment.before_refund', $this->records->toView($payment), $amount, $reason), fn (mixed $message): bool => is_string($message) && $message !== ''));
        if ($blocked !== []) {
            throw PaymentRejected::refundBlocked($blocked);
        }
        $this->create($paymentId, $amount, $reason, $idempotencyKey, $approval, $owed);
    }

    /**
     * Hoàn toàn bộ phần còn hoàn được, tính trong khoá payment: không còn gì (đã hoàn bởi luồng khác) hoặc chưa thu tiền →
     * không làm gì, không lỗi. Yêu cầu đang chờ duyệt của khoản này bị thay thế: khách nhận lại đủ, không phụ thuộc người duyệt.
     */
    public function refundRemaining(int $paymentId, string $reason, string $idempotencyKey): void
    {
        $this->create($paymentId, null, $reason, $idempotencyKey);
    }

    /**
     * Hoàn theo đơn: lấy từ khoản mới nhất đủ số cần hoàn. Đơn có khoản thu thêm khi giao (L117) mà không khoản nào đủ → chia
     * qua các khoản, mới nhất trước; phần đầu mang `$idempotencyKey`, phần sau thêm id khoản.
     */
    public function refundOrder(int $orderId, Money $amount, string $reason, string $idempotencyKey, bool $approval = false): void
    {
        DB::transaction(function () use ($orderId, $amount, $reason, $idempotencyKey, $approval): void {
            $payments = $this->records->lockOrderPayments($orderId);
            if (Refund::query()->where('idempotency_key', $idempotencyKey)->exists()) {
                return;
            }
            $refundable = $payments->filter(fn (Payment $payment): bool => $payment->status->hasCollected())->sortByDesc('id')
                ->mapWithKeys(fn (Payment $payment): array => [$payment->id => $payment->refundable()])->all();
            $shares = RefundRules::split($refundable, $amount->amount) ?? throw PaymentRejected::refundExceeds(array_sum($refundable));
            foreach (array_keys($shares) as $index => $paymentId) {
                $this->refund($paymentId, Money::of($shares[$paymentId], $amount->currency->code), $reason, $index === 0 ? $idempotencyKey : "{$idempotencyKey}:{$paymentId}", $approval, owed: true);
            }
        }, attempts: 3);
    }

    /**
     * Tổng đơn đổi `$difference` trước khi giao (huỷ một phần, sửa đơn L117). Gọi trong transaction sửa đơn, một lần mỗi lần
     * sửa; vận đơn dựng lại sau đó mang số phải thu mới.
     *
     * Giảm: trừ vào khoản đang chờ thu khi giao, phần còn lại hoàn từ khoản đã thu. Tăng: cộng vào khoản đang chờ thu khi
     * giao; đơn đã trả đủ thì mở một khoản thu thêm khi giao ({@see Payment::isSupplement()}). Thanh toán online chưa trả
     * không sửa được (OrderPolicy).
     */
    public function settleAmountChange(int $orderId, int $difference, string $reason, string $idempotencyKey): void
    {
        if ($difference === 0) {
            return;
        }

        DB::transaction(function () use ($orderId, $difference, $reason, $idempotencyKey): void {
            // Cùng thứ tự khoá với ghi nhận tiền (khoá chính, id tăng dần): IPN/thu COD đến cùng lúc không deadlock.
            $payments = $this->records->lockOrderPayments($orderId);
            $due = $payments->first(fn (Payment $payment): bool => $payment->status === PaymentStatus::Pending && $this->records->collectsOnDelivery($payment->gateway_code));

            if ($difference > 0) {
                $due === null ? $this->openSupplement($orderId, $difference) : $this->changeAmountDue($due, $due->amount + $difference, $idempotencyKey);
            } else {
                $refund = -$difference;
                if ($due !== null) {
                    [$left, $refund] = CodRules::reduce((int) $due->amount, $refund);
                    $this->changeAmountDue($due, $left, $idempotencyKey);
                }
                if ($refund > 0 && $payments->contains(fn (Payment $payment): bool => $payment->status->hasCollected())) {
                    $this->refundOrder($orderId, Money::of($refund, (string) $payments->first()->currency_code), $reason, $idempotencyKey);
                }
            }
            $this->syncSupplementDue($orderId);
        }, attempts: 3);
    }

    /** Ghi lên đơn phần còn phải thu thêm khi giao; gọi sau mỗi lần khoản thu thêm đổi số tiền hoặc trạng thái. */
    public function syncSupplementDue(int $orderId): void
    {
        $this->transitions->setSupplementDue($orderId, (int) Payment::query()->where('order_id', $orderId)->where('status', PaymentStatus::Pending)->get()
            ->filter(fn (Payment $payment): bool => $payment->isSupplement())->sum('amount'));
    }

    private function changeAmountDue(Payment $payment, int $amount, string $change): void
    {
        $from = (int) $payment->amount;
        // Khoản thu thêm về 0: đơn đã trả đủ, không còn gì phải thu.
        $payment->update($amount === 0 && $payment->isSupplement()
            ? ['status' => $payment->status->transitionTo(PaymentStatus::Cancelled), 'lock_version' => $payment->lock_version + 1]
            : ['amount' => $amount, 'lock_version' => $payment->lock_version + 1]);
        $this->audit->record('payment.amount_due_changed', 'payment', $payment->id, ['from' => $from, 'to' => $amount, 'change' => $change]);
    }

    private function openSupplement(int $orderId, int $amount): void
    {
        $gateway = $this->gateways->collectOnDelivery() ?? throw PaymentRejected::noCollectOnDelivery();
        $order = $this->orders->find($orderId) ?? throw PaymentRejected::notFound();
        $payment = Payment::query()->create([
            'public_id' => (string) Str::ulid(), 'order_id' => $orderId, 'gateway_code' => $gateway->code(), 'amount' => $amount,
            'currency_code' => $order->currencyCode, 'status' => PaymentStatus::Pending, 'expires_at' => null, 'meta' => ['supplement' => true],
        ]);
        $this->audit->record('payment.supplement_opened', 'payment', $payment->id, ['amount' => $amount]);
    }

    /**
     * @return array<string, RefundPayout>
     */
    public function payouts(): array
    {
        return $this->extensions->implementations(RefundPayout::TAG, RefundPayout::class);
    }

    /**
     * Chuyển trả khoản hoàn "chờ chuyển trả" qua plugin (EP v3 X5): gọi ngoài transaction; thành công → ghi nhận đã chuyển
     * trả với tham chiếu; lỗi → trả về "chờ chuyển trả", ném PaymentRejected với thông báo của plugin. Trả tham chiếu giao dịch.
     *
     * Trước khi gọi kênh, khoản hoàn được **giành** bằng UPDATE có điều kiện `requested → paying_out`: hai lần bấm cùng lúc
     * chỉ một lần gọi kênh — không chuyển tiền hai lần. Tiến trình chết giữa chừng → khoản hoàn nằm ở `paying_out` (hiện
     * "Đang chuyển trả"): nhân viên kiểm tra ngân hàng rồi bấm "Đã chuyển trả".
     */
    public function payoutRefund(int $refundId, string $channel): string
    {
        $payout = $this->payouts()[$channel] ?? throw PaymentRejected::notFound();
        $refund = Refund::query()->whereKey($refundId)->firstOrFail();
        if ($this->claim($refundId, RefundStatus::Requested, RefundStatus::PayingOut) === 0) {
            throw PaymentRejected::invalidState((string) Refund::query()->whereKey($refundId)->value('status'));
        }
        $payment = Payment::query()->whereKey($refund->payment_id)->firstOrFail();
        $order = $this->orders->find($payment->order_id);
        $result = new PayoutResult(false, null, null);
        try {
            ExternalCalls::guard("payment.refund_payout:{$channel}");
            $result = $this->extensions->call($payout, fn () => $payout->payout(new RefundData(
                (string) $refund->public_id, (string) $payment->public_id, (string) $order?->number, (int) $refund->amount, (string) $payment->currency_code, (string) $refund->reason,
                ['full_name' => (string) ($order?->recipient['full_name'] ?? ''), 'phone' => (string) ($order?->recipient['phone'] ?? '')],
            )), $result, 'payment.refund_payout');
        } finally {
            if (! $result->successful) {
                $this->claim($refundId, RefundStatus::PayingOut, RefundStatus::Requested);
            }
        }
        if (! $result->successful) {
            throw PaymentRejected::payoutFailed($payout->label(), (string) ($result->message ?? ''));
        }
        $this->completeManualRefund($refund->id, __('payment::texts.refund_service.pay_out_via_label', ['label' => $payout->label()]).($result->reference === null ? '' : ": {$result->reference}"));

        return (string) $result->reference;
    }

    /**
     * Nhân viên đã chuyển trả tiền (hoàn thủ công: COD, chuyển khoản), hoặc kênh chuyển trả báo thành công.
     */
    public function completeManualRefund(int $refundId, string $note): void
    {
        DB::transaction(function () use ($refundId, $note): void {
            $refund = Refund::query()->whereKey($refundId)->lockForUpdate()->firstOrFail();
            if (! RefundStatus::from((string) $refund->status)->canComplete()) {
                return;
            }

            $refund->update(['status' => RefundStatus::Completed->value]);
            $payment = Payment::query()->whereKey($refund->payment_id)->firstOrFail();
            $this->audit->record('payment.refund_completed', 'refund', $refund->id, ['amount' => $refund->amount, 'note' => $note]);
            event(new RefundCompleted($refund->id, $payment->id, $payment->order_id, (int) $refund->amount, $refund->public_id, $payment->public_id));
        }, attempts: 3);
    }

    /**
     * Duyệt yêu cầu hoàn: từ đây mới ghi nhận hoàn trên khoản thanh toán và đơn, gọi cổng hoặc chờ chuyển trả. Đang bật hoàn
     * hai bước thì người tạo không tự duyệt được; đã tắt thì khoản chờ còn lại ai có quyền duyệt cũng duyệt được.
     */
    public function approve(int $refundId): void
    {
        [$refund, $payment] = DB::transaction(function () use ($refundId): array {
            [$refund, $payment] = $this->lockPendingApproval($refundId);
            $staffId = $this->staffId();
            if ($this->requiresOtherApprover($refund)) {
                throw PaymentRejected::refundSelfApproval();
            }
            $amount = (int) $refund->amount;
            $refund->fill(['status' => $this->initialStatus($payment, $amount)->value, 'decided_by_id' => $staffId, 'decided_at' => now()])->save();
            $payment->refund_pending_amount -= $amount;
            $this->audit->record('payment.refund_approved', 'refund', $refund->id, ['amount' => $amount, 'reason' => $refund->reason]);
            $this->commit($refund, $payment);

            return [$refund, $payment];
        }, attempts: 3);

        $this->sendToGateway($refund, $payment);
    }

    /** Người đang thao tác chính là người tạo yêu cầu, và cửa hàng đang bật hoàn hai bước. */
    public function requiresOtherApprover(Refund $refund): bool
    {
        $staffId = $this->staffId();

        return $staffId !== null && $refund->requested_by_type === ActorType::Staff->value && $refund->requested_by_id === $staffId && $this->approvalRequired();
    }

    /**
     * Từ chối yêu cầu hoàn: trả lại phần giữ chỗ. Yêu cầu từ nghiệp vụ đã chốt (đổi/trả) thì đưa vào "Đối soát lệch", vì cửa hàng
     * vẫn còn nợ khách: nhân viên tạo khoản hoàn đúng số hoặc ghi cách xử lý.
     */
    public function reject(int $refundId, string $note): void
    {
        DB::transaction(function () use ($refundId, $note): void {
            [$refund, $payment] = $this->lockPendingApproval($refundId);
            $refund->update(['status' => RefundStatus::Rejected->value, 'decided_by_id' => $this->staffId(), 'decided_at' => now(), 'decision_note' => mb_substr($note, 0, 255)]);
            $payment->update(['refund_pending_amount' => $payment->refund_pending_amount - (int) $refund->amount, 'lock_version' => $payment->lock_version + 1]);
            $this->audit->record('payment.refund_rejected', 'refund', $refund->id, ['amount' => (int) $refund->amount, 'note' => $note]);
            if ($refund->owed) {
                $this->reconciliations->record('payment', "refund-rejected:{$refund->public_id}", false, $payment->order_id, $payment->id, (int) $refund->amount, 0,
                    __('payment::texts.refund_service.owed_refund_rejected', ['reason' => PaymentLabels::refundReason($refund->reason), 'note' => $note]));
            }
        }, attempts: 3);
    }

    /**
     * Khoá theo cùng thứ tự với lúc tạo (khoản thanh toán trước, khoản hoàn sau).
     *
     * @return array{0: Refund, 1: Payment}
     */
    private function lockPendingApproval(int $refundId): array
    {
        $payment = Payment::query()->whereKey(Refund::query()->whereKey($refundId)->firstOrFail()->payment_id)->lockForUpdate()->firstOrFail();
        $refund = Refund::query()->whereKey($refundId)->lockForUpdate()->firstOrFail();
        if ($refund->status !== RefundStatus::PendingApproval->value) {
            throw PaymentRejected::refundDecided();
        }

        return [$refund, $payment];
    }

    /**
     * @param  Money|null  $amount  null = phần còn hoàn được (0 hoặc chưa thu → bỏ qua)
     */
    private function create(int $paymentId, ?Money $amount, string $reason, string $idempotencyKey, bool $approval = false, bool $owed = false): void
    {
        if (Refund::query()->where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        [$refund, $payment] = DB::transaction(function () use ($paymentId, $amount, $reason, $idempotencyKey, $approval, $owed): array {
            $payment = Payment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();
            if (Refund::query()->where('idempotency_key', $idempotencyKey)->exists()) {
                return [null, $payment];
            }
            if ($amount === null && $payment->refund_pending_amount > 0) {
                $this->supersedePending($payment);
            }
            $decision = RefundRules::decide($payment->status, (int) $payment->amount, (int) $payment->refunded_amount + (int) $payment->refund_pending_amount, $amount?->amount);
            match ($decision->outcome) {
                RefundDecision::NOT_COLLECTED => throw PaymentRejected::invalidState($payment->status->value),
                RefundDecision::EXCEEDS => throw PaymentRejected::refundExceeds($decision->refundable),
                default => null,
            };
            if ($decision->outcome === RefundDecision::SKIP) {
                return [null, $payment];
            }

            $actor = $this->context->has() ? $this->context->actor() : null;

            $refund = Refund::query()->create([
                'public_id' => (string) Str::ulid(), 'payment_id' => $payment->id, 'amount' => $decision->amount,
                'status' => ($approval ? RefundStatus::PendingApproval : $this->initialStatus($payment, $decision->amount))->value, 'reason' => mb_substr($reason, 0, 255), 'idempotency_key' => $idempotencyKey,
                'requested_by_type' => $actor?->type->value, 'requested_by_id' => $actor?->id, 'owed' => $owed,
            ]);
            if ($approval) {
                $payment->update(['refund_pending_amount' => $payment->refund_pending_amount + $decision->amount, 'lock_version' => $payment->lock_version + 1]);
                $this->audit->record('payment.refund_requested', 'refund', $refund->id, ['amount' => $decision->amount, 'reason' => $reason]);

                return [null, $payment];
            }
            $this->audit->record('payment.refund_created', 'payment', $payment->id, ['refund' => $refund->public_id, 'amount' => $decision->amount, 'reason' => $reason]);
            $this->commit($refund, $payment);

            return [$refund, $payment];
        }, attempts: 3);

        if ($refund !== null) {
            $this->sendToGateway($refund, $payment);
        }
    }

    /** Lệnh hoàn có hiệu lực: cộng vào số đã hoàn, đổi trạng thái khoản thanh toán và đơn. Gọi trong khoá payment. */
    private function commit(Refund $refund, Payment $payment): void
    {
        $amount = (int) $refund->amount;
        $refunded = $payment->refunded_amount + $amount;
        $status = $payment->status->transitionTo(RefundRules::statusAfterRefund((int) $payment->amount, $refunded));
        $payment->update(['refunded_amount' => $refunded, 'status' => $status, 'lock_version' => $payment->lock_version + 1]);
        $orderStatus = $this->orderStatusAfterRefund($payment, $status, (string) $refund->reason);
        if ($orderStatus !== null) {
            $this->transitions->setPaymentStatus($payment->order_id, $orderStatus->value, "refund:{$refund->public_id}", 'system');
        }
        event(new RefundCreated($refund->id, $payment->id, $payment->order_id, $amount, $refund->status));
        if ($refund->status === RefundStatus::Requested->value) {
            event(new RefundAwaitingPayout($refund->id, $payment->id, $payment->order_id, $amount));
        }
    }

    /** Đang trong transaction của nghiệp vụ gọi (vd. hoàn tất đổi trả): chỉ gọi cổng khi nghiệp vụ đó commit. */
    private function sendToGateway(Refund $refund, Payment $payment): void
    {
        if ($refund->status === RefundStatus::Processing->value) {
            DB::afterCommit(fn () => $this->executeGatewayRefund($refund, $payment));
        }
    }

    /** Cổng tự hoàn được số này không, tính theo phần chưa hoàn của khoản (gồm cả phần đang chờ duyệt). */
    private function initialStatus(Payment $payment, int $amount): RefundStatus
    {
        $gateway = $this->gateways->get($payment->gateway_code);

        return RefundStatus::initial(RefundRules::isAutomatic($gateway instanceof RefundsPayments, (bool) $gateway?->capabilities()->partialRefund,
            $amount, RefundRules::refundable((int) $payment->amount, (int) $payment->refunded_amount)));
    }

    /** Bỏ các yêu cầu đang chờ duyệt của khoản: lệnh hoàn toàn bộ sắp ghi đã gồm cả phần đó. */
    private function supersedePending(Payment $payment): void
    {
        foreach (Refund::query()->where('payment_id', $payment->id)->where('status', RefundStatus::PendingApproval->value)->lockForUpdate()->get() as $refund) {
            $refund->update(['status' => RefundStatus::Superseded->value, 'decided_at' => now()]);
            $this->audit->record('payment.refund_superseded', 'refund', $refund->id, ['amount' => (int) $refund->amount]);
        }
        $payment->refund_pending_amount = 0;
        $payment->save();
    }

    private function staffId(): ?int
    {
        $actor = $this->context->has() ? $this->context->actor() : null;

        return $actor?->type === ActorType::Staff ? $actor->id : null;
    }

    /**
     * Trạng thái thanh toán của đơn sau khi hoàn một khoản; null = giữ nguyên. Hoàn lượt thu trùng: đơn vẫn được trả bằng lượt
     * khác → giữ theo lượt đó. Khoản chính và khoản thu thêm khi giao (L117) cùng trả cho đơn → còn giữ tiền ở một trong hai là
     * hoàn một phần.
     */
    private function orderStatusAfterRefund(Payment $payment, PaymentStatus $status, string $reason): ?PaymentStatus
    {
        $others = Payment::query()->where('order_id', $payment->order_id)->whereKeyNot($payment->id)->get()
            ->filter(fn (Payment $other): bool => $other->status->hasCollected());
        if ($others->isEmpty()) {
            return $status;
        }

        return $reason !== self::DUPLICATE && ($payment->isSupplement() || $others->contains(fn (Payment $other): bool => $other->isSupplement()))
            ? PaymentStatus::PartiallyRefunded
            : null;
    }

    /**
     * Chốt các khoản hoàn còn "đang hoàn" quá `$olderThanMinutes` phút (`vani:payment:refunds`): cổng hoàn bất đồng bộ báo
     * `Pending`, hoặc tiến trình chết trước khi gọi cổng. Cổng `TracksRefunds` đã trả lời lệnh hoàn → tra trạng thái;
     * cổng khác, hoặc lệnh chưa từng gửi tới cổng → gọi `refund()` cùng khoá idempotency. Trả số khoản hoàn đã chốt (xong hoặc chuyển sang hoàn tay).
     */
    public function syncProcessing(int $olderThanMinutes = 10): int
    {
        $settled = 0;
        Refund::query()->where('status', RefundStatus::Processing->value)->where('updated_at', '<', now()->subMinutes($olderThanMinutes))
            ->orderBy('id')->chunkById(100, function (Collection $batch) use (&$settled): void {
                foreach ($batch as $refund) {
                    $payment = Payment::query()->whereKey($refund->payment_id)->firstOrFail();
                    $gateway = $this->gateways->get($payment->gateway_code);
                    $settled += $this->executeGatewayRefund($refund, $payment, $gateway instanceof TracksRefunds && $this->answered($refund)) === RefundOutcome::Pending ? 0 : 1;
                }
            });

        return $settled;
    }

    /**
     * Cổng đã trả lời lệnh hoàn này (có tham chiếu, hoặc dòng đã được chạm sau khi tạo). Chưa → tra trạng thái là vô nghĩa,
     * khoản hoàn sẽ treo mãi "đang hoàn".
     */
    private function answered(Refund $refund): bool
    {
        return $refund->gateway_reference !== null || $refund->updated_at?->gt($refund->created_at) === true;
    }

    /**
     * Gọi cổng (ngoài transaction) rồi ghi kết quả: `Succeeded` → đã hoàn; `Pending` → giữ "đang hoàn" kèm tham chiếu;
     * `Failed`/lỗi/cổng không còn → chờ nhân viên hoàn tay (số đã cam kết hoàn giữ nguyên).
     */
    private function executeGatewayRefund(Refund $refund, Payment $payment, bool $track = false): RefundOutcome
    {
        $gateway = $this->gateways->get($payment->gateway_code);

        try {
            $data = $this->records->toData($payment);
            ExternalCalls::guard("payment.refund:{$payment->gateway_code}");
            $result = match (true) {
                $track && $gateway instanceof TracksRefunds => $gateway->refundStatus($data, $refund->idempotency_key, $refund->gateway_reference),
                $gateway instanceof RefundsPayments => $gateway->refund($data, Money::of((int) $refund->amount, $payment->currency_code), $refund->idempotency_key),
                default => RefundResult::failed(),
            };
        } catch (ExternalCallInTransaction $exception) {
            throw $exception; // lỗi lập trình (gọi cổng trong transaction) — không biến thành "hoàn thất bại"
        } catch (Throwable $exception) {
            Log::error('Hoàn tiền qua cổng lỗi — chờ nhân viên xử lý.', ['refund' => $refund->public_id, 'exception' => $exception]);
            $result = RefundResult::failed($exception->getMessage());
        }

        return DB::transaction(function () use ($refund, $payment, $result): RefundOutcome {
            $locked = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== RefundStatus::Processing->value) {
                return RefundOutcome::Succeeded; // Lần chạy khác đã chốt.
            }

            match ($result->outcome) {
                RefundOutcome::Succeeded => $this->completeGatewayRefund($locked, $payment, $result->gatewayReference),
                RefundOutcome::Pending => $locked->update(['gateway_reference' => $result->gatewayReference ?? $locked->gateway_reference, 'updated_at' => now()]),
                RefundOutcome::Failed => $this->leaveToStaff($locked, $payment),
            };
            if ($result->outcome === RefundOutcome::Failed && $result->message !== null) {
                $this->audit->record('payment.refund_gateway_failed', 'refund', $locked->id, ['message' => mb_substr($result->message, 0, 255)]);
            }

            return $result->outcome;
        }, attempts: 3);
    }

    private function leaveToStaff(Refund $refund, Payment $payment): void
    {
        $refund->update(['status' => RefundStatus::Requested->value]);
        event(new RefundAwaitingPayout($refund->id, $payment->id, $payment->order_id, (int) $refund->amount));
    }

    private function completeGatewayRefund(Refund $refund, Payment $payment, ?string $gatewayReference): void
    {
        $reference = $gatewayReference ?? $refund->gateway_reference;
        $refund->update(['status' => RefundStatus::Completed->value, 'gateway_reference' => $reference]);
        $this->records->recordTransaction($payment, 'refund', $reference ?? "refund:{$refund->public_id}", -1 * (int) $refund->amount, 'completed', []);
        event(new RefundCompleted($refund->id, $payment->id, $payment->order_id, (int) $refund->amount, $refund->public_id, $payment->public_id));
    }

    /** Chuyển trạng thái khoản hoàn có điều kiện (giành/nhả quyền chuyển trả); trả số dòng đổi. */
    private function claim(int $refundId, RefundStatus $from, RefundStatus $to): int
    {
        return Refund::query()->whereKey($refundId)->where('status', $from->value)->update(['status' => $to->value, 'updated_at' => now()]);
    }
}
