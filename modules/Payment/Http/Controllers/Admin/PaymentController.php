<?php

declare(strict_types=1);

namespace Modules\Payment\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Application\AdminQueries;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Application\PaymentLabels;
use Modules\Payment\Application\PaymentService;
use Modules\Payment\Application\ReconciliationLedger;
use Modules\Payment\Application\RefundAccountBook;
use Modules\Payment\Application\RefundApprovals;
use Modules\Payment\Application\RefundService;
use Modules\Payment\Contracts\CapturesLater;
use Modules\Payment\Contracts\Data\RefundAccountData;
use Modules\Payment\Contracts\RefundAccounts;
use Modules\Payment\Domain\PaymentStatus;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\Refund;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Http\BulkResult;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\StoreClock;

final class PaymentController
{
    public function __construct(private readonly AdminQueries $queries) {}

    public function home(): RedirectResponse
    {
        Gate::authorize('payments.view');

        return redirect()->route('admin.payment.payments.index');
    }

    public function index(Request $request, OrderReader $orders, GatewayRegistry $gateways, PaymentService $service, AdminScreen $screen, PluginDirectory $plugins, RefundAccountBook $refundAccounts, RefundApprovals $approvals): Response
    {
        Gate::authorize('payments.view');
        $extensionFilters = array_filter((array) $request->query('ext', []), 'is_string');
        $extensionIds = $screen->filterIds('payment', $extensionFilters);
        $status = $request->query('status');
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $perPage = ListPage::perPage($request);
        $sort = ListSort::fromRequest($request, ['amount' => 'payments.amount', 'created_at' => 'payments.created_at']);
        $orderId = $search === '' ? null : ($orders->findByNumber($search)->id ?? 0);
        $page = $this->queries->payments(is_string($status) ? $status : '', $orderId, $extensionIds, $perPage, $sort);
        $payments = collect($page->items());
        $refunds = $this->queries->refundsAwaitingPayout($orderId);
        $refundOrders = $this->queries->paymentOrders($refunds->pluck('payment_id')->all());
        $refundCurrencies = $this->queries->paymentCurrencies($refunds->pluck('payment_id')->all());
        $accounts = $refundAccounts->forOrders(array_values(array_unique($refundOrders)));
        $pendingApprovals = $approvals->pending($orderId);
        $reconciliation = app(ReconciliationLedger::class)->open(orderId: $orderId);
        $numbers = $orders->numbers(array_values(array_unique([
            ...$payments->pluck('order_id')->map(fn (mixed $id): int => (int) $id)->all(),
            ...array_values($refundOrders),
            ...array_column($pendingApprovals, 'order_id'),
            ...array_filter(array_column($reconciliation, 'order_id')),
        ])));

        return Inertia::render('Payment::Payments/Index', [
            'baseUrl' => route('admin.payment.payments.index'),
            'labels' => __('payment::labels'),
            'status' => $status,
            'search' => $search,
            'sort' => $sort?->toArray(),
            'statuses' => array_column(PaymentStatus::cases(), 'value'),
            // Tab trạng thái (L116): số đếm theo bộ lọc đơn/plugin, không theo trạng thái đang chọn.
            'counts' => $this->queries->statusCounts($orderId, $extensionIds),
            'payments' => $payments->map(fn (Payment $payment): array => [
                'id' => $payment->id,
                'order_number' => $numbers[$payment->order_id] ?? null,
                'order_url' => route('admin.orders.orders.show', ['order' => $payment->order_id]),
                'gateway' => $gateways->get($payment->gateway_code)?->label() ?? $payment->gateway_code,
                'status' => $payment->status->value,
                'amount' => $payment->amount,
                'currency' => $payment->currency_code,
                'refunded_amount' => $payment->refunded_amount,
                'created_at' => StoreClock::format($payment->created_at),
                'expires_at' => StoreClock::format($payment->expires_at),
                'can_confirm' => in_array($payment->status, [PaymentStatus::Pending, PaymentStatus::Failed, PaymentStatus::Expired], true)
                    && ($gateways->get($payment->gateway_code)?->capabilities()->manualConfirmation ?? false),
                'can_collect' => $service->canCollectCodManually($payment),
                'can_capture' => $payment->status === PaymentStatus::Authorized && $gateways->get($payment->gateway_code) instanceof CapturesLater,
                'can_refund' => $payment->status->hasCollected() && $payment->refundable() > 0,
                'refund_pending_amount' => $payment->refund_pending_amount,
                'refundable' => $payment->refundable(),
            ])->all(),
            'pagination' => ListPage::props($page),
            // EP v3 X5: kênh chuyển trả của plugin; dòng đối soát lệch chờ xử lý.
            'payouts' => array_values(array_map(fn (mixed $payout): array => ['code' => $payout->code(), 'label' => $payout->label()], $service->payouts())),
            'reconciliationUrl' => route('admin.payment.reconciliation.bulk-resolve'),
            'reconciliation' => array_map(fn (array $entry): array => [...$entry,
                // Nguồn do plugin ghi là id plugin.
                'source' => $plugins->find($entry['source'])->name ?? PaymentLabels::reconciliationSource($entry['source']),
                'order_number' => $numbers[$entry['order_id']] ?? null,
                'order_url' => $entry['order_id'] === null ? null : route('admin.orders.orders.show', ['order' => $entry['order_id']]),
            ], $reconciliation),
            'refunds' => $refunds->map(fn (Refund $refund): array => [
                'id' => $refund->id, 'payment_id' => $refund->payment_id, 'amount' => $refund->amount, 'currency' => $refundCurrencies[$refund->payment_id] ?? null, 'reason' => PaymentLabels::refundReason($refund->reason), 'paying_out' => $refund->status === 'paying_out',
                'created_at' => StoreClock::format($refund->created_at),
                'order_number' => $numbers[$refundOrders[$refund->payment_id] ?? 0] ?? null,
                // Tài khoản khách nhận tiền (L152): đủ số chỉ cho người được hoàn tiền.
                'account' => ($accounts[$refundOrders[$refund->payment_id] ?? 0] ?? null)?->toView(Gate::allows('payments.refund')),
                'order_url' => isset($refundOrders[$refund->payment_id]) ? route('admin.orders.orders.show', ['order' => $refundOrders[$refund->payment_id]]) : null,
            ])->all(),
            // Hoàn tiền hai bước: yêu cầu chờ người khác duyệt.
            'approvals' => array_map(fn (array $approval): array => [...$approval,
                'order_number' => $numbers[$approval['order_id']] ?? null,
                'order_url' => route('admin.orders.orders.show', ['order' => $approval['order_id']]),
            ], $pendingApprovals),
            'can' => [
                'confirm' => Gate::allows('payments.confirm'),
                'refund' => Gate::allows('payments.refund'),
                'approve_refund' => Gate::allows('payments.approve_refund'),
            ],
            // Cột/lọc/thao tác hàng loạt/công cụ tải file của plugin (EP v3 X1) — vd. nhập sao kê ngân hàng.
            'extensions' => $screen->listProps('payment', $payments->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(), $extensionFilters),
        ]);
    }

    public function confirm(Payment $payment, Request $request, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('payments.confirm');
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $payments->confirmManually($payment->id, $data['note']);

        return back()->with('success', __('payment::messages.confirmed'));
    }

    /**
     * Ghi nhận đã thu tiền khi giao (COD) — shop tự giao hoặc hãng không báo giao thành công.
     */
    public function collect(Payment $payment, Request $request, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('payments.confirm');
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $payments->collectCodManually($payment->id, $data['note']);

        return back()->with('success', __('payment::messages.cod_collected'));
    }

    /**
     * Thu khoản đang giữ tiền (cổng CapturesLater) — khi chưa tự thu lúc vận đơn rời kho hoặc `capture_on = manual`.
     */
    public function capture(Payment $payment, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('payments.confirm');
        $payments->captureAuthorized($payment->id, 'staff');

        return back()->with('success', __('payment::messages.captured'));
    }

    public function refund(Payment $payment, Request $request, PaymentService $payments, RefundService $refunds): RedirectResponse
    {
        Gate::authorize('payments.refund');
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'max:64', Rule::unique('refunds', 'idempotency_key')],
        ]);
        $payments->refund($payment->id, Money::of((int) $data['amount'], $payment->currency_code), $data['reason'], 'admin:'.Str::lower($data['idempotency_key']));

        return back()->with('success', __($refunds->approvalRequired() ? 'payment::messages.refund_submitted' : 'payment::messages.refund_created'));
    }

    public function approveRefund(Refund $refund, RefundService $refunds): RedirectResponse
    {
        Gate::authorize('payments.approve_refund');
        $refunds->approve($refund->id);

        return back()->with('success', __('payment::messages.refund_approved'));
    }

    public function rejectRefund(Refund $refund, Request $request, RefundService $refunds): RedirectResponse
    {
        Gate::authorize('payments.approve_refund');
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $refunds->reject($refund->id, $data['note']);

        return back()->with('success', __('payment::messages.refund_rejected'));
    }

    /**
     * Chuyển trả khoản hoàn qua kênh của plugin (EP v3 X5).
     */
    public function payout(Refund $refund, string $channel, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('payments.refund');
        $label = ($payments->payouts()[$channel] ?? abort(404))->label();
        $reference = $payments->payoutRefund($refund->id, $channel);

        return back()->with('success', __('payment::messages.payout_done', ['channel' => $label, 'reference' => $reference]));
    }

    /**
     * Tài khoản khách nhận tiền hoàn của đơn (L152). Người ghi nhận tiền cũng nhập được vì là người nghe máy khách.
     */
    public function saveRefundAccount(int $order, Request $request, OrderReader $orders, RefundAccounts $accounts): RedirectResponse
    {
        Gate::authorize(Gate::allows('payments.refund') ? 'payments.refund' : 'payments.confirm');
        abort_if($orders->find($order) === null, 404);
        $data = $request->validate(RefundAccountData::rules(required: true), attributes: RefundAccountData::attributes());
        $account = RefundAccountData::fromInput($data);
        abort_if($account === null, 422);
        $accounts->save($order, $account, RefundAccounts::SOURCE_STAFF);

        return back()->with('success', __('payment::messages.refund_account_saved'));
    }

    public function resolveReconciliation(int $entry, Request $request, ReconciliationLedger $ledger): RedirectResponse
    {
        Gate::authorize('payments.confirm');
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $ledger->resolve($entry, $data['note']);

        return back()->with('success', __('payment::messages.reconciliation_resolved'));
    }

    public function resolveReconciliations(Request $request, ReconciliationLedger $ledger): RedirectResponse
    {
        Gate::authorize('payments.confirm');
        $data = $request->validate([
            'ids' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'note' => ['required', 'string', 'max:255'],
        ]);
        $ids = array_map('intval', $data['ids']);
        $resolved = $ledger->resolveMany($ids, $data['note']);
        $skipped = array_values(array_diff($ids, $resolved));
        $entries = $ledger->entries($skipped);
        $result = new BulkResult;
        foreach ($skipped as $id) {
            $entry = $entries[$id] ?? null;
            $orderId = $entry['order_id'] ?? null;
            $result->skip($entry['reference'] ?? "#{$id}", match ($entry['status'] ?? null) {
                'matched' => __('payment::messages.reconciliation_skip_matched'),
                null => __('payment::messages.reconciliation_skip_missing'),
                default => __('payment::messages.reconciliation_skip_resolved'),
            }, $orderId === null ? null : route('admin.orders.orders.show', ['order' => $orderId]));
        }

        return $result->flash(back(), __('payment::messages.reconciliations_resolved', ['count' => count($resolved), 'skipped' => count($skipped)]));
    }

    public function completeRefund(Refund $refund, Request $request, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('payments.refund');
        abort_unless($this->queries->paymentExists((int) $refund->payment_id), 404);
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $payments->completeManualRefund($refund->id, $data['note']);

        return back()->with('success', __('payment::messages.refund_completed'));
    }
}
