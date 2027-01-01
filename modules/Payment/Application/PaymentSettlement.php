<?php

declare(strict_types=1);

namespace Modules\Payment\Application;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\Data\ReservationRequest;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Inventory\Contracts\StockUnavailable;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderLineComponent;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Payment\Contracts\CapturesLater;
use Modules\Payment\Contracts\Data\CallbackOutcome;
use Modules\Payment\Contracts\Data\GatewayCallback;
use Modules\Payment\Contracts\Data\GatewayPaymentStatus;
use Modules\Payment\Contracts\PaymentRejected;
use Modules\Payment\Domain\AuthorizationAction;
use Modules\Payment\Domain\AuthorizationCommandStatus;
use Modules\Payment\Domain\CodRules;
use Modules\Payment\Domain\PaymentAmount;
use Modules\Payment\Domain\PaymentStatus;
use Modules\Payment\Events\LateTransferRecorded;
use Modules\Payment\Events\PaymentAuthorized;
use Modules\Payment\Events\PaymentCaptured;
use Modules\Payment\Events\PaymentFailed;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\ExternalCalls;
use Throwable;

/**
 * Ghi nhận tiền vào/ra của khoản thanh toán (docs/10-payment/payment.md): callback/IPN, thu khoản giữ tiền, xác nhận tay,
 * thu COD, hết hạn, đơn huỷ. Luôn: khoá payment → xác minh số tiền → ghi giao dịch (unique chống trùng) → đổi trạng thái
 * theo máy trạng thái của Domain → cập nhật đơn, trong cùng transaction. Gọi cổng ngoài transaction.
 *
 * Một đơn có thể có nhiều lượt thanh toán (thanh toán lại, đổi cổng). Mọi lần ghi nhận tiền khoá **tất cả** khoản của đơn
 * theo id tăng dần: các lượt được xử lý tuần tự, đơn chỉ thu một lần — lượt về sau khi đơn đã được trả bằng lượt khác tự
 * hoàn (`duplicate_payment`) hoặc huỷ giữ tiền; lượt thắng huỷ các lượt còn chờ. Khoản thu thêm khi giao của đơn đã trả
 * (`Payment::isSupplement()`, L117) không phải lượt trùng: cộng với khoản chính mới đủ tổng đơn.
 */
final class PaymentSettlement
{
    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly InventoryReservation $inventory,
        private readonly OrderReader $orders,
        private readonly OrderTransitions $transitions,
        private readonly AuditLogger $audit,
        private readonly PaymentRecords $records,
        private readonly RefundService $refunds,
        private readonly AuthorizationCommands $commands,
    ) {}

    /**
     * Ghi nhận callback/IPN đã xác minh, trả kết quả chi tiết (cổng CallbackResponder dùng để chọn mã phản hồi).
     *
     * @throws PaymentRejected không có khoản thanh toán
     */
    public function processCallback(string $gatewayCode, GatewayCallback $callback, string $type = 'callback'): CallbackOutcome
    {
        return DB::transaction(function () use ($gatewayCode, $callback, $type): CallbackOutcome {
            $paymentId = Payment::query()->where('public_id', $callback->paymentPublicId)->where('gateway_code', $gatewayCode)->value('id')
                ?? throw PaymentRejected::notFound();
            $payment = $this->lockWithSiblings((int) $paymentId);
            // Đã từng thu (kể cả đã hoàn hết) → IPN "đã trả" khác mã giao dịch là bản trùng, không ghi nhận lại.
            $collectedBefore = $payment->status->everCollected();

            if ($callback->status->settles() && ! PaymentAmount::matches((int) $payment->amount, $payment->currency_code, $callback->amount)) {
                Log::warning('Số tiền thanh toán không khớp — không ghi nhận, cần kiểm tra.', ['payment' => $payment->public_id, 'expected' => $payment->amount, 'received' => $callback->amount->amount]);
                $this->records->amountMismatch($payment, $callback->amount, __('payment::texts.payment_settlement.captured_amount_does_not_match'));

                return CallbackOutcome::AmountMismatch;
            }
            if (! $this->records->recordTransaction($payment, $type, $callback->gatewayTransactionId, $callback->amount->amount, $callback->status->value, $callback->maskedPayload)) {
                return CallbackOutcome::Duplicate;
            }

            if ($collectedBefore) {
                return CallbackOutcome::Duplicate;
            }

            match ($callback->status) {
                GatewayPaymentStatus::Paid => $this->capture($payment, $callback->amount, "gateway:{$gatewayCode}"),
                GatewayPaymentStatus::Authorized => $this->authorize($payment, $callback->amount, "gateway:{$gatewayCode}"),
                GatewayPaymentStatus::Failed => $this->fail($payment, "gateway:{$gatewayCode}"),
                GatewayPaymentStatus::Pending => null,
            };

            return CallbackOutcome::Applied;
        }, attempts: 3);
    }

    /**
     * Thu khoản đang giữ tiền qua cổng CapturesLater (vận đơn rời kho hoặc nhân viên bấm). Ghi lệnh thu trước rồi gọi cổng
     * ngoài transaction: tiến trình chết giữa chừng thì `vani:payment:authorizations` gửi lại cùng khoá idempotency.
     * Idempotent theo payment — gọi lại sau khi đã thu thì bỏ qua.
     */
    public function captureAuthorized(int $paymentId, string $source): void
    {
        $payment = Payment::query()->findOrFail($paymentId);
        if ($payment->status->everCollected()) {
            return;
        }
        $gateway = $this->gateways->get($payment->gateway_code);
        if ($payment->status !== PaymentStatus::Authorized || ! $gateway instanceof CapturesLater) {
            throw PaymentRejected::invalidState($payment->status->value);
        }

        $amount = Money::of($payment->amount, $payment->currency_code);
        $command = $this->commands->request($payment, AuthorizationAction::Capture, $source);
        $this->commands->reopen($command, $source);
        $this->commands->begin($command);
        ExternalCalls::guard("payment.capture:{$payment->gateway_code}");
        try {
            $result = $gateway->capture($this->records->toData($payment), $amount, "capture:{$payment->public_id}");
        } catch (Throwable $exception) {
            $this->commands->interrupted($command, $payment, $exception->getMessage());

            throw $exception;
        }
        if (! $result->successful) {
            Log::warning('Cổng từ chối thu khoản đã giữ tiền.', ['payment' => $payment->public_id, 'message' => $result->message]);
            $this->commands->fail($command, $payment, (string) $result->message);
            throw PaymentRejected::captureFailed((string) $result->message);
        }

        DB::transaction(function () use ($paymentId, $amount, $result, $source, $command): void {
            $payment = $this->lockWithSiblings($paymentId);
            if ($this->records->recordTransaction($payment, 'capture', $result->gatewayReference ?? "capture:{$payment->public_id}", $amount->amount, GatewayPaymentStatus::Paid->value, [])) {
                $this->capture($payment, $amount, $source);
            }
            $this->commands->complete($command, $payment);
        }, attempts: 3);
    }

    public function confirmManually(int $paymentId, string $note): void
    {
        DB::transaction(function () use ($paymentId, $note): void {
            $payment = $this->lockWithSiblings($paymentId);
            if ($payment->status->everCollected()) {
                return;
            }
            if (! $this->canConfirmManually($payment)) {
                throw PaymentRejected::invalidState($payment->status->value);
            }
            $cod = $this->codReplacing($payment);
            if ($cod !== null && $this->codTransactions($cod)->isNotEmpty()) {
                throw PaymentRejected::codPartlyCollected();
            }

            $this->records->recordTransaction($payment, 'confirm', "manual:{$payment->public_id}", $payment->amount, GatewayPaymentStatus::Paid->value, ['note' => $note]);
            $this->capture($payment, Money::of($payment->amount, $payment->currency_code), 'staff');
            if ($cod !== null) {
                // Tiền về sau khi khách đổi sang trả khi nhận hàng: khoản COD vừa bị huỷ, vận đơn phải về thu hộ 0 đ.
                $this->transitions->setPaymentMethod($payment->order_id, $payment->gateway_code, 'late_transfer', 'staff');
                event(new LateTransferRecorded($payment->order_id));
            }
            $this->audit->record('payment.confirmed_manually', 'payment', $payment->id, ['amount' => $payment->amount, 'note' => $note]);
        }, attempts: 3);
    }

    /** Hiện nút "Xác nhận đã nhận tiền" ở Admin. */
    public function canConfirmManually(Payment $payment): bool
    {
        return ($this->gateways->get($payment->gateway_code)?->capabilities()->manualConfirmation ?? false)
            && ($payment->status->canConfirmManually() || $this->codReplacing($payment) !== null);
    }

    /**
     * Khoản thu khi giao đang chờ đã thay khoản chuyển khoản này. Số tiền khác (đơn đã sửa sau khi đổi) → null: xác nhận số cũ
     * sẽ ghi đơn đã trả đủ trong khi chưa đủ.
     */
    private function codReplacing(Payment $transfer): ?Payment
    {
        return $transfer->status !== PaymentStatus::Cancelled ? null
            : Payment::query()->where('order_id', $transfer->order_id)->where('status', PaymentStatus::Pending)->get()
                ->first(fn (Payment $payment): bool => $payment->replacesTransfer($transfer) && $payment->amount === $transfer->amount);
    }

    /**
     * Hãng báo giao thành công vận đơn có COD → ghi nhận đã thu (cod_collected). Idempotent theo vận đơn.
     *
     * Đơn tách nhiều kiện thu theo giá trị từng kiện (0.5.36, L37): mỗi kiện một giao dịch `cod_collected`, cộng dồn; đủ tổng
     * khoản thanh toán mới chuyển "đã thu"; thu vượt → "Đối soát lệch" như trước.
     */
    public function collectCod(int $orderId, int $amount, string $shipmentReference, ?int $expected = null): void
    {
        DB::transaction(function () use ($orderId, $amount, $shipmentReference, $expected): void {
            $candidates = $this->records->lockOrderPayments($orderId)
                ->filter(fn (Payment $candidate): bool => $this->records->collectsOnDelivery($candidate->gateway_code));
            // Đơn có thể có hai khoản thu khi giao: khoản chính đã thu và khoản thu thêm (L117) — hãng đang nộp khoản còn chờ.
            $payment = $candidates->first(fn (Payment $candidate): bool => $candidate->status === PaymentStatus::Pending) ?? $candidates->first();
            if ($payment === null || $payment->status->everCollected()) {
                return;
            }
            $transactions = $this->codTransactions($payment);
            if ($transactions->contains(fn (\stdClass $transaction): bool => $transaction->gateway_transaction_id === $shipmentReference)) {
                return;
            }
            $remaining = max(0, $payment->amount - (int) $transactions->sum('amount'));
            $expected ??= $remaining;
            if ($amount !== $expected || $amount > $remaining) {
                $expected = $amount === $expected ? $remaining : $expected;
                // Hãng thu thiếu/thừa so với kiện (hoặc so với phần còn phải thu): không ghi nhận, vào "Đối soát lệch".
                Log::warning('Số tiền thu hộ không khớp — không ghi nhận, cần kiểm tra.', ['payment' => $payment->public_id, 'expected' => $expected, 'received' => $amount]);
                $this->records->amountMismatch($payment, Money::of($amount, $payment->currency_code), __('payment::texts.payment_settlement.captured_amount_does_not_match'), $expected);

                return;
            }
            if (! $this->records->recordTransaction($payment, 'cod_collected', $shipmentReference, $amount, GatewayPaymentStatus::Paid->value, [])) {
                return;
            }
            if ($amount < $remaining) {
                // Còn kiện chưa giao: chờ đủ tiền mới ghi nhận đã thu.
                return;
            }

            $this->capture($payment, Money::of($payment->amount, $payment->currency_code), 'carrier', 'cod_collected');
        }, attempts: 3);
    }

    /**
     * Tổng đơn đổi (huỷ một phần, sửa đơn, chốt theo phần đã giao). Khoản COD đã thu một phần không giảm xuống dưới số đã
     * thu: vừa đủ thì ghi nhận đã thu, phần thu thừa thì hoàn. Trường hợp khác: {@see RefundService::settleAmountChange()}.
     */
    public function settleAmountChange(int $orderId, int $difference, string $reason, string $idempotencyKey): void
    {
        DB::transaction(function () use ($orderId, $difference, $reason, $idempotencyKey): void {
            $due = $this->records->lockOrderPayments($orderId)->first(fn (Payment $payment): bool => $payment->status === PaymentStatus::Pending
                && $this->records->collectsOnDelivery($payment->gateway_code));
            $collected = $due === null || $difference >= 0 ? 0 : (int) $this->codTransactions($due)->sum('amount');
            if ($due === null || $collected === 0) {
                $this->refunds->settleAmountChange($orderId, $difference, $reason, $idempotencyKey);

                return;
            }

            $target = $due->amount + $difference;
            $left = max($target, $collected);
            $this->refunds->settleAmountChange($orderId, $left - $due->amount, $reason, $idempotencyKey);
            if ($left === $collected) {
                $this->capture($due->refresh(), Money::of($collected, $due->currency_code), 'system', 'cod_collected');
            }
            if ($left > $target) {
                $this->refunds->refundOrder($orderId, Money::of($left - $target, $due->currency_code), $reason, $idempotencyKey);
            }
        }, attempts: 3);
    }

    /**
     * Nhân viên ghi nhận đã thu tiền khi giao (shop tự giao, hãng không báo giao thành công, đơn hoàn tất ngoài trình tự).
     * Idempotent: đã thu thì bỏ qua; hãng báo giao sau đó không ghi nhận lần hai. Đơn đã huỷ thì từ chối.
     */
    public function collectCodManually(int $paymentId, string $note): void
    {
        DB::transaction(function () use ($paymentId, $note): void {
            $payment = $this->lockWithSiblings($paymentId);
            if ($payment->status->everCollected()) {
                return;
            }
            if (! $this->canCollectCodManually($payment) || $this->orders->find($payment->order_id)?->status === OrderStatus::Cancelled) {
                throw PaymentRejected::invalidState($payment->status->value);
            }

            $remaining = $payment->amount - (int) $this->codTransactions($payment)->sum('amount');
            if ($remaining < 0) {
                throw PaymentRejected::invalidState($payment->status->value);
            }
            if ($remaining > 0) {
                $this->records->recordTransaction($payment, 'cod_collected', "manual:{$payment->public_id}", $remaining, GatewayPaymentStatus::Paid->value, ['note' => $note]);
            }
            $this->capture($payment, Money::of($payment->amount, $payment->currency_code), 'staff', 'cod_collected');
            $this->audit->record('payment.cod_collected_manually', 'payment', $payment->id, ['amount' => $remaining, 'note' => $note]);
        }, attempts: 3);
    }

    /** @return SupportCollection<int, \stdClass> */
    private function codTransactions(Payment $payment): SupportCollection
    {
        // Locking read tránh dùng snapshot trước khi khoản thu của kiện trước commit.
        return DB::table('payment_transactions')->where('payment_id', $payment->id)
            ->where('type', 'cod_collected')->where('status', GatewayPaymentStatus::Paid->value)
            ->lockForUpdate()->get(['gateway_transaction_id', 'amount']);
    }

    /**
     * Khoản thu khi giao đang chờ — hiện nút "Đã thu tiền" ở Admin (đơn huỷ thì khoản này đã bị huỷ theo đơn).
     */
    public function canCollectCodManually(Payment $payment): bool
    {
        return CodRules::canCollectManually($payment->status, (int) $payment->amount, $this->records->collectsOnDelivery($payment->gateway_code));
    }

    /**
     * Hết hạn thanh toán → payment expired + huỷ đơn, nhả hàng và hoàn lượt khuyến mãi cùng transaction.
     */
    public function expire(int $paymentId): bool
    {
        return DB::transaction(function () use ($paymentId): bool {
            $payment = Payment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();
            if (! $payment->status->closesWithoutCollection() || $payment->expires_at === null || $payment->expires_at->isFuture()) {
                return false;
            }

            $this->move($payment, PaymentStatus::Expired);
            $order = $this->orders->find($payment->order_id);
            if ($order !== null && $order->status === OrderStatus::Pending) {
                $this->transitions->transition($order->id, OrderStatus::Cancelled, 'payment_timeout', 'system');
            }

            return true;
        }, attempts: 3);
    }

    /**
     * Đơn huỷ → huỷ payment chưa thu; payment đã thu thì hoàn tiền (tự động nếu cổng hỗ trợ, không thì chờ nhân viên).
     */
    public function settleCancelledOrder(int $orderId, string $reason): void
    {
        DB::transaction(function () use ($orderId, $reason): void {
            // Locking read thấy cả lượt mới mà retry vừa chèn sau khi transaction huỷ đã đọc snapshot.
            $payments = Payment::query()->where('order_id', $orderId)->orderBy('id')->lockForUpdate()->get();
            foreach ($payments as $payment) {
                if ($payment->status->closesWithoutCollection()) {
                    $this->move($payment, PaymentStatus::Cancelled);
                }
                if ($payment->status === PaymentStatus::Authorized) {
                    $this->requestVoid($payment, $reason);
                } elseif ($payment->status->hasCollected()) {
                    $this->refunds->refundRemaining($payment->id, "order_cancelled:{$reason}", "order-cancel:{$orderId}:{$payment->id}");
                }
            }

            $this->refunds->syncSupplementDue($orderId);
            $collectedOrAuthorized = $payments->contains(fn (Payment $payment): bool => $payment->status->everCollected() || $payment->status === PaymentStatus::Authorized);
            if ($payments->isNotEmpty() && ! $collectedOrAuthorized) {
                $this->transitions->setPaymentStatus($orderId, 'voided', 'order_cancelled', 'system');
            }
        }, attempts: 3);
    }

    /**
     * Ghi lệnh huỷ giữ tiền trong transaction đang mở, gọi cổng sau commit: đơn huỷ khi đang giữ tiền, lượt khác của đơn đã
     * thắng, hoặc cổng báo giữ tiền sau khi khoản đã đóng.
     */
    private function requestVoid(Payment $payment, string $reason): void
    {
        $this->commands->request($payment, AuthorizationAction::Void, $reason);
        DB::afterCommit(fn () => $this->voidAuthorization($payment->id));
    }

    /**
     * Gửi lệnh huỷ giữ tiền đang chờ tới cổng. Idempotent: khoản đã thu hoặc đã huỷ giữ tiền → khép lệnh. Cổng lỗi → giữ
     * lệnh, `vani:payment:authorizations` gửi lại; cổng từ chối → "Đối soát lệch" để CSKH xử lý.
     */
    public function voidAuthorization(int $paymentId): void
    {
        $command = $this->commands->find($paymentId, AuthorizationAction::Void);
        if ($command === null || $command->status !== AuthorizationCommandStatus::Pending) {
            return;
        }
        $payment = Payment::query()->whereKey($paymentId)->firstOrFail();
        if ($payment->status->everCollected() || DB::table('payment_transactions')->where('payment_id', $paymentId)->where('type', 'void')->exists()) {
            $this->commands->complete($command, $payment);

            return;
        }
        $gateway = $this->gateways->get($payment->gateway_code);
        ExternalCalls::guard("payment.void:{$payment->gateway_code}");
        $this->commands->begin($command);
        try {
            $result = $gateway instanceof CapturesLater ? $gateway->void($this->records->toData($payment), "void:{$payment->public_id}") : null;
        } catch (Throwable $exception) {
            Log::warning('Huỷ giữ tiền ở cổng lỗi — sẽ gửi lại.', ['payment' => $payment->public_id, 'error' => $exception->getMessage()]);
            $this->commands->interrupted($command, $payment, $exception->getMessage());

            return;
        }
        if ($result === null || ! $result->successful) {
            Log::warning('Không huỷ được khoản giữ tiền — cần xử lý thủ công.', ['payment' => $payment->public_id, 'message' => $result?->message]);
            $this->commands->fail($command, $payment, (string) $result?->message);

            return;
        }

        DB::transaction(function () use ($payment, $result, $command): void {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $recorded = ! $locked->status->everCollected()
                && $this->records->recordTransaction($locked, 'void', $result->gatewayReference ?? "void:{$locked->public_id}", $locked->amount, 'voided', ['reason' => $command->reason]);
            if ($recorded && $locked->status === PaymentStatus::Authorized) {
                $this->move($locked, PaymentStatus::Cancelled);
            }
            $this->commands->complete($command, $locked);
        }, attempts: 3);
    }

    private function capture(Payment $payment, Money $amount, string $source, string $orderPaymentStatus = 'paid'): void
    {
        if (! PaymentAmount::matches((int) $payment->amount, $payment->currency_code, $amount)) {
            Log::warning('Số tiền thanh toán không khớp — không ghi nhận, cần kiểm tra.', ['payment' => $payment->public_id, 'expected' => $payment->amount, 'received' => $amount->amount]);
            $this->records->amountMismatch($payment, $amount, __('payment::texts.payment_settlement.captured_amount_does_not_match'));

            return;
        }
        if ($payment->status->everCollected()) {
            return;
        }
        $siblings = $this->siblings($payment);

        $this->move($payment, PaymentStatus::Paid, ['paid_at' => now()]);
        event(new PaymentCaptured($payment->id, $payment->order_id, $payment->amount, $payment->gateway_code, $payment->public_id));

        if ($payment->isSupplement()) {
            // Phần thu thêm khi giao của đơn đã trả trước (L117): trạng thái thanh toán của đơn giữ theo khoản chính.
            $this->refunds->syncSupplementDue($payment->order_id);
            if ($this->orders->find($payment->order_id)?->status === OrderStatus::Cancelled) {
                $this->refunds->refundRemaining($payment->id, 'late_payment_after_cancel', "late-payment:{$payment->id}");
            }

            return;
        }
        if ($siblings->contains(fn (Payment $sibling): bool => $sibling->status->everCollected())) {
            // Đơn đã được trả bằng lượt khác (khách thanh toán lại rồi lượt cũ mới báo về): tiền thu trùng → tự hoàn,
            // trạng thái thanh toán của đơn giữ theo lượt đã thu. Ghi lệnh hoàn ngay trong transaction này (RefundService chỉ
            // gọi cổng sau commit): tiến trình chết sau commit vẫn còn lệnh hoàn (L122).
            Log::warning('Đơn đã được thanh toán bằng lượt khác — tự hoàn khoản thu trùng.', ['payment' => $payment->public_id, 'order_id' => $payment->order_id]);
            $this->refunds->refundRemaining($payment->id, RefundService::DUPLICATE, "duplicate-payment:{$payment->id}");

            return;
        }
        $this->closeSiblings($siblings);

        $order = $this->orders->find($payment->order_id);
        if ($order === null) {
            return;
        }

        $this->transitions->setPaymentStatus($order->id, $orderPaymentStatus, "payment:{$payment->public_id}", $source);
        if ($this->confirmOrder($order, 'payment_captured', $source)) {
            // Đơn đã huỷ (trước đó, đúng lúc IPN đến, hoặc vì hết hàng): đã thu tiền → hoàn phần còn lại (huỷ đơn có thể đã
            // hoàn trước — tính trong khoá payment, không hoàn hai lần), CSKH theo dõi. Cùng transaction như trên.
            Log::warning('Thanh toán về sau khi đơn đã huỷ — tạo yêu cầu hoàn tiền.', ['payment' => $payment->public_id, 'order' => $order->number]);
            $this->refunds->refundRemaining($payment->id, 'late_payment_after_cancel', "late-payment:{$payment->id}");
        }
    }

    /**
     * Cổng báo đã giữ tiền: payment authorized, đơn xác nhận (hàng đã giữ), tiền thu sau.
     */
    private function authorize(Payment $payment, Money $amount, string $source): void
    {
        if (! PaymentAmount::matches((int) $payment->amount, $payment->currency_code, $amount)) {
            Log::warning('Số tiền giữ không khớp — không ghi nhận, cần kiểm tra.', ['payment' => $payment->public_id, 'expected' => $payment->amount, 'received' => $amount->amount]);
            $this->records->amountMismatch($payment, $amount, __('payment::texts.payment_settlement.authorised_amount_does_not_match'));

            return;
        }
        if (! in_array($payment->status, [PaymentStatus::Pending, PaymentStatus::Failed], true)) {
            if (in_array($payment->status, [PaymentStatus::Cancelled, PaymentStatus::Expired], true)) {
                // Giữ tiền về sau khi khoản đã đóng (đơn huỷ, đã thanh toán lại bằng lượt khác, hết hạn): không ai thu
                // khoản này → huỷ giữ tiền, không để tiền của khách bị giữ tới khi cổng tự nhả.
                Log::warning('Cổng báo giữ tiền cho khoản đã đóng — huỷ giữ tiền.', ['payment' => $payment->public_id, 'status' => $payment->status->value]);
                $this->requestVoid($payment, 'late_authorization');
            }

            return;
        }
        $siblings = $this->siblings($payment);

        $this->move($payment, PaymentStatus::Authorized);
        event(new PaymentAuthorized($payment->id, $payment->order_id, $payment->amount, $payment->gateway_code));

        if ($siblings->contains(fn (Payment $sibling): bool => $sibling->status->everCollected() || $sibling->status === PaymentStatus::Authorized)) {
            Log::warning('Đơn đã được thanh toán bằng lượt khác — huỷ khoản giữ tiền trùng.', ['payment' => $payment->public_id, 'order_id' => $payment->order_id]);
            $this->requestVoid($payment, 'duplicate_authorization');

            return;
        }
        $this->closeSiblings($siblings);

        $order = $this->orders->find($payment->order_id);
        if ($order === null) {
            return;
        }
        $this->transitions->setPaymentStatus($order->id, 'authorized', "payment:{$payment->public_id}", $source);
        if ($this->confirmOrder($order, 'payment_authorized', $source)) {
            $this->requestVoid($payment, 'order_cancelled');
        }
    }

    /**
     * Sau khi thu/giữ tiền: đơn còn chờ → giữ hàng rồi xác nhận; đơn đã qua bước chờ → chỉ bỏ hạn tự nhả hàng. Khoá đơn
     * trước khi quyết định (khách huỷ đúng lúc IPN đến không chen giữa). Trả true khi đơn đã huỷ — kể cả huỷ ở đây vì hàng
     * giữ đã tự nhả (job hết hạn thanh toán chạy chậm) mà không còn đủ hàng để giữ lại (L80): listener huỷ đơn hoàn tiền /
     * huỷ giữ tiền, không xác nhận một đơn không có hàng.
     */
    private function confirmOrder(OrderData $order, string $reason, string $source): bool
    {
        $this->transitions->lock($order->id);
        $order = $this->orders->find($order->id) ?? $order;
        if ($order->status === OrderStatus::Cancelled) {
            return true;
        }
        if ($order->status !== OrderStatus::Pending) {
            $this->inventory->retain($order->reservationKey);

            return false;
        }
        if (! $this->holdStock($order)) {
            Log::warning('Hàng giữ của đơn đã tự nhả và không còn đủ hàng khi tiền về — huỷ đơn, hoàn tiền.', ['order' => $order->number]);
            $this->transitions->transition($order->id, OrderStatus::Cancelled, 'stock_unavailable_after_payment', 'system');

            return true;
        }
        $this->transitions->transition($order->id, OrderStatus::Confirmed, $reason, $source);

        return false;
    }

    /**
     * Giữ hàng cho đơn đã thu/giữ tiền, không hạn tự nhả. Hàng giữ lúc đặt đã tự nhả (quá hạn) → giữ lại theo dòng đơn
     * với cùng khoá giữ hàng; không đủ hàng → false.
     */
    private function holdStock(OrderData $order): bool
    {
        $this->inventory->retain($order->reservationKey);
        if ($this->inventory->reservedLines($order->reservationKey) !== []) {
            return true;
        }

        $lines = array_values(array_filter($this->orders->lines($order->id), fn (OrderLineData $line): bool => $line->quantity > 0));
        if ($lines === []) {
            return true;
        }

        try {
            $this->inventory->reserve(new ReservationRequest(
                $order->reservationKey,
                array_map(fn (OrderLineData $line): ReservationLine => new ReservationLine($line->variantId, $line->quantity, OrderLineComponent::quantities($line->components)), $lines),
            ));
        } catch (StockUnavailable) {
            return false;
        }
        Log::warning('Hàng giữ của đơn đã tự nhả trước khi tiền về — đã giữ lại hàng.', ['order' => $order->number]);

        return true;
    }

    private function fail(Payment $payment, string $source): void
    {
        if ($payment->status !== PaymentStatus::Pending) {
            return;
        }

        $this->move($payment, PaymentStatus::Failed);
        $this->transitions->setPaymentStatus($payment->order_id, 'failed', "payment:{$payment->public_id}", $source);
        event(new PaymentFailed($payment->id, $payment->order_id, $payment->gateway_code));
    }

    /**
     * Khoá mọi khoản thanh toán của đơn theo id tăng dần (thứ tự cố định → không deadlock giữa các lượt) và trả khoản cần
     * xử lý. Ai ghi nhận tiền cũng đi qua đây trước khi gọi capture()/authorize() — hai lượt của cùng đơn không cùng thắng.
     */
    private function lockWithSiblings(int $paymentId): Payment
    {
        $orderId = Payment::query()->whereKey($paymentId)->value('order_id')
            ?? throw (new ModelNotFoundException)->setModel(Payment::class, [$paymentId]);

        return $this->records->lockOrderPayments((int) $orderId)->firstWhere('id', $paymentId)
            ?? throw (new ModelNotFoundException)->setModel(Payment::class, [$paymentId]);
    }

    /**
     * Các khoản khác của đơn, đọc mới trong khoá (đã khoá bởi lockWithSiblings).
     *
     * @return Collection<int, Payment>
     */
    private function siblings(Payment $payment): Collection
    {
        return $this->records->lockOrderPayments((int) $payment->order_id, [$payment->id]);
    }

    /**
     * Lượt này đã thắng: lượt còn chờ/lỗi bị huỷ (khách không trả thêm lần nữa), lượt đang giữ tiền được huỷ giữ tiền.
     *
     * @param  Collection<int, Payment>  $siblings
     */
    private function closeSiblings(Collection $siblings): void
    {
        foreach ($siblings as $sibling) {
            if ($sibling->status->closesWithoutCollection()) {
                $this->move($sibling, PaymentStatus::Cancelled);
            } elseif ($sibling->status === PaymentStatus::Authorized) {
                $this->requestVoid($sibling, 'superseded_by_payment');
            }
        }
    }

    /**
     * Đổi trạng thái theo máy trạng thái của Domain (+ khoá lạc quan).
     *
     * @param  array<string, mixed>  $extra
     */
    private function move(Payment $payment, PaymentStatus $to, array $extra = []): void
    {
        $payment->update(['status' => $payment->status->transitionTo($to), 'lock_version' => $payment->lock_version + 1, ...$extra]);
    }
}
