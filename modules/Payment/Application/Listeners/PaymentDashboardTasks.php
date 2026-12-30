<?php

declare(strict_types=1);

namespace Modules\Payment\Application\Listeners;

use Illuminate\Support\Facades\Gate;
use Modules\Payment\Application\ReconciliationLedger;
use Modules\Payment\Application\RefundApprovals;
use Modules\Payment\Persistence\Models\Refund;

/**
 * Ô "Việc cần làm" của thanh toán (0.3.101): khoản hoàn chờ nhân viên chuyển trả (COD / chuyển khoản — cổng không tự hoàn).
 */
final class PaymentDashboardTasks
{
    /**
     * @return list<array{key: string, label: string, count: int, url: string, tone: string, order: int}>
     */
    public function __invoke(): array
    {
        if (! Gate::allows('payments.view')) {
            return [];
        }

        $approvals = Gate::allows('payments.approve_refund') ? app(RefundApprovals::class)->count() : 0;
        $mismatches = app(ReconciliationLedger::class)->openCount();

        return [...($approvals > 0 ? [[
            'key' => 'payments.refunds_pending_approval', 'label' => __('payment::texts.payment_dashboard_tasks.refund_pending_approval'), 'count' => $approvals,
            'url' => route('admin.payment.payments.index').'#refund-approvals', 'tone' => 'warning', 'order' => 59,
        ]] : []), ...($mismatches > 0 ? [[
            'key' => 'payments.reconciliation_mismatch', 'label' => __('payment::texts.payment_dashboard_tasks.reconciliation_mismatches'), 'count' => $mismatches, 'hint' => __('payment::texts.payment_dashboard_tasks.statement_does_not_match_order'),
            'url' => route('admin.payment.payments.index').'#reconciliation', 'tone' => 'warning', 'order' => 61,
        ]] : []), [
            'key' => 'payments.refunds_requested', 'label' => __('payment::texts.payment_dashboard_tasks.refund_awaiting_payout'), 'count' => Refund::query()->whereIn('status', ['requested', 'paying_out'])->count(),
            'url' => route('admin.payment.payments.index').'#refunds', 'tone' => 'warning', 'order' => 60,
        ]];
    }
}
