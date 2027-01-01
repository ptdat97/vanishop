<?php

declare(strict_types=1);

namespace Modules\Payment\Application\Listeners;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Application\PaymentService;
use Modules\Payment\Application\RefundAccountBook;
use Modules\Payment\Application\RefundApprovals;
use Modules\Payment\Domain\RefundStatus;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\Refund;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreClock;

/**
 * Thẻ "Thanh toán" trên trang đơn Admin (slot vani.admin.order.sidebar) — 0.3.96: nhãn trạng thái, thao tác ngay trên trang
 * đơn: xác nhận đã nhận chuyển khoản (bước tiếp theo khi đơn chờ thanh toán), ghi nhận đã thu COD, hoàn tiền, đánh dấu đã chuyển trả. Giao dịch
 * gộp vào lịch sử đơn (slot vani.admin.order.timeline).
 */
final class OrderPaymentPanel
{
    public function __construct(private readonly GatewayRegistry $gateways, private readonly MoneyFormatter $money, private readonly PaymentService $payments, private readonly RefundAccountBook $refundAccounts, private readonly RefundApprovals $approvals) {}

    /**
     * @return array{title: string, rows: list<array{label: string, value: string}>, link: array{label: string, url: string}, actions: list<array<string, mixed>>}
     */
    public function __invoke(OrderDetail $order): array
    {
        $money = fn (int $amount): string => $this->money->formatAmount($amount, $order->currencyCode);
        $labels = (array) __('payment::labels.payment_status');
        $rows = [];
        $actions = [];
        $base = route('admin.payment.payments.index');
        $refundsWaiting = false;
        foreach (Payment::query()->where('order_id', $order->id)->orderBy('id')->get() as $payment) {
            $gateway = $this->gateways->get($payment->gateway_code);
            $label = $gateway?->label() ?? $payment->gateway_code;
            $rows[] = ['label' => $payment->isSupplement() ? __('payment::texts.order_payment_panel.supplement', ['label' => $label]) : $label, 'value' => ($labels[$payment->status->value] ?? $payment->status->value).' · '.$money($payment->amount)];
            $pendingRefunds = Refund::query()->where('payment_id', $payment->id)->whereIn('status', ['requested', 'paying_out'])->get();
            $refundsWaiting = $refundsWaiting || $pendingRefunds->isNotEmpty();
            // `refunded_amount` tính từ lúc có lệnh hoàn: phần chưa chuyển cho khách để riêng, không gọi là "đã hoàn".
            $awaitingPayout = (int) $pendingRefunds->sum('amount');
            if ($payment->refunded_amount > $awaitingPayout) {
                $rows[] = ['label' => __('payment::texts.order_payment_panel.refunded'), 'value' => $money($payment->refunded_amount - $awaitingPayout)];
            }
            if ($awaitingPayout > 0) {
                $rows[] = ['label' => __('payment::texts.order_payment_panel.awaiting_payout'), 'value' => $money($awaitingPayout)];
            }

            if (Gate::allows('payments.confirm') && $this->payments->canConfirmManually($payment)) {
                $actions[] = ['key' => "{$payment->id}-confirm", 'label' => __('payment::texts.order_payment_panel.confirm_money_received'), 'url' => "{$base}/{$payment->id}/confirm", 'primary' => true, 'tone' => 'primary',
                    'fields' => [['key' => 'note', 'label' => __('payment::texts.order_payment_panel.note_bank_transaction_id_checked'), 'required' => true]]];
            }
            if (Gate::allows('payments.confirm') && $order->orderStatus !== 'cancelled' && $this->payments->canCollectCodManually($payment)) {
                $actions[] = ['key' => "{$payment->id}-collect", 'label' => __('payment::texts.order_payment_panel.cash_collected').$money($payment->amount), 'url' => "{$base}/{$payment->id}/collect", 'tone' => 'secondary',
                    'fields' => [['key' => 'note', 'label' => __('payment::texts.order_payment_panel.note_collected_store_delivered_itself'), 'required' => true]]];
            }
            if (Gate::allows('payments.refund')) {
                if ($payment->status->hasCollected() && $payment->refundable() > 0) {
                    $actions[] = ['key' => "{$payment->id}-refund", 'label' => __('payment::texts.order_payment_panel.refund'), 'url' => "{$base}/{$payment->id}/refunds", 'tone' => 'secondary',
                        'data' => ['idempotency_key' => (string) Str::ulid()],
                        'fields' => [
                            ['key' => 'amount', 'label' => __('payment::texts.order_payment_panel.refund_amount_most').$money($payment->refundable()).')', 'required' => true, 'value' => (string) $payment->refundable()],
                            ['key' => 'reason', 'label' => __('payment::texts.order_payment_panel.reason'), 'required' => true],
                        ]];
                }
                foreach ($pendingRefunds as $refund) {
                    $actions[] = ['key' => "refund-{$refund->id}-complete", 'label' => __('payment::texts.order_payment_panel.refund_paid').$money($refund->amount), 'url' => route('admin.payment.refunds.complete', $refund->id), 'tone' => 'secondary',
                        'fields' => [['key' => 'note', 'label' => __('payment::texts.order_payment_panel.note_refund_transfer_transaction_id'), 'required' => true]]];
                }
            }
        }

        foreach ($this->approvals->pending($order->id) as $approval) {
            $rows[] = ['label' => __('payment::texts.order_payment_panel.refund_pending_approval'), 'value' => implode(' · ', array_filter([$money($approval['amount']), $approval['reason'], $approval['requested_by']]))];
            if (Gate::allows('payments.approve_refund')) {
                if (! $approval['own']) {
                    $actions[] = ['key' => "refund-{$approval['id']}-approve", 'label' => __('payment::texts.order_payment_panel.approve_refund', ['amount' => $money($approval['amount'])]), 'url' => route('admin.payment.refunds.approve', $approval['id']), 'tone' => 'primary',
                        'confirm' => __('payment::texts.order_payment_panel.approve_refund_confirm', ['reason' => $approval['reason']])];
                }
                $actions[] = ['key' => "refund-{$approval['id']}-reject", 'label' => __('payment::texts.order_payment_panel.reject_refund'), 'url' => route('admin.payment.refunds.reject', $approval['id']), 'tone' => 'danger',
                    'fields' => [['key' => 'note', 'label' => __('payment::texts.order_payment_panel.reject_refund_reason'), 'required' => true]]];
            }
        }
        foreach ($this->rejectedRefunds($order->id) as $refund) {
            $rows[] = ['label' => __('payment::texts.order_payment_panel.refund_rejected'), 'value' => $money($refund->amount).' · '.$refund->decision_note];
        }

        // Tài khoản khách nhận tiền hoàn (L152): hiện khi đã có, hoặc khi đơn sắp phải chuyển trả tay.
        $account = $this->refundAccounts->forOrder($order->id);
        $canRefund = Gate::allows('payments.refund');
        if ($account !== null) {
            $rows[] = ['label' => __('payment::texts.refund_account.title'), 'value' => $account->text($canRefund)];
        }
        if (($canRefund || Gate::allows('payments.confirm')) && ($account !== null || (($refundsWaiting || $order->returnStatus !== 'none') && $this->refundAccounts->neededFor($order->id)))) {
            $shown = $canRefund ? $account : null;
            $actions[] = ['key' => 'refund-account', 'label' => __($account === null ? 'payment::texts.refund_account.add' : 'payment::texts.refund_account.edit'), 'url' => route('admin.payment.refund-accounts.store', ['order' => $order->id]), 'tone' => 'secondary',
                'fields' => [
                    ['key' => 'bank_name', 'label' => __('payment::texts.refund_account.bank_name'), 'required' => true, 'value' => $shown->bankName ?? ''],
                    ['key' => 'account_number', 'label' => __('payment::texts.refund_account.account_number'), 'required' => true, 'value' => $shown->accountNumber ?? ''],
                    ['key' => 'account_holder', 'label' => __('payment::texts.refund_account.account_holder'), 'required' => true, 'value' => $shown->accountHolder ?? ''],
                ]];
        }

        return [
            'title' => __('payment::texts.order_payment_panel.payment'),
            'rows' => $rows === [] ? [['label' => __('payment::texts.order_payment_panel.no_payments_yet'), 'value' => '']] : $rows,
            'link' => ['label' => __('payment::texts.order_payment_panel.payment_management'), 'url' => $base],
            'actions' => $actions,
        ];
    }

    /**
     * @return Collection<int, Refund>
     */
    private function rejectedRefunds(int $orderId): Collection
    {
        return Refund::query()->whereIn('payment_id', Payment::query()->select('id')->where('order_id', $orderId))->where('status', RefundStatus::Rejected->value)->orderBy('id')->get();
    }

    /**
     * Giao dịch xác nhận/thu/hoàn của đơn cho lịch sử trang đơn (bỏ bước khởi tạo/truy vấn kỹ thuật).
     *
     * @return list<array{ts: int, at: string, kind: string, title: string, detail: string|null}>
     */
    public function timeline(OrderDetail $order): array
    {
        $statuses = (array) __('payment::labels.payment_status');
        $types = ['callback' => __('payment::texts.order_payment_panel.gateway_reported_result'), 'confirm' => __('payment::texts.order_payment_panel.confirm_payment'), 'capture' => __('payment::texts.order_payment_panel.capture'), 'refund' => __('payment::texts.order_payment_panel.refund'), 'cod_collected' => __('payment::texts.order_payment_panel.cod_collected')];

        return DB::table('payment_transactions')->join('payments', 'payments.id', '=', 'payment_transactions.payment_id')
            ->where('payments.order_id', $order->id)
            ->whereIn('payment_transactions.type', array_keys($types))
            ->orderBy('payment_transactions.id')
            ->get(['payment_transactions.type', 'payment_transactions.amount', 'payment_transactions.status', 'payment_transactions.created_at'])
            ->map(fn (object $row): array => [
                'ts' => strtotime((string) $row->created_at.' UTC') ?: 0,
                'at' => (string) StoreClock::format((string) $row->created_at),
                'kind' => 'payment',
                'title' => __('payment::texts.order_payment_panel.payment_2').$types[$row->type],
                // Kết quả cổng báo cần biết đậu hay rớt; các bước còn lại chỉ ghi khi đã xong.
                'detail' => implode(' · ', array_filter([
                    $row->amount === null ? null : $this->money->formatAmount((int) $row->amount, $order->currencyCode),
                    $row->type === 'callback' ? ($statuses[$row->status] ?? $row->status) : null,
                ])) ?: null,
            ])->all();
    }
}
