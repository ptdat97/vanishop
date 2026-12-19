<?php

declare(strict_types=1);

namespace Plugin\Workflow\Http\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Customer\Contracts\Customers;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Contracts\PhoneNumberPolicy;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Support\StoreClock;
use Plugin\Workflow\Jobs\ProcessRun;
use Plugin\Workflow\Persistence\WorkflowRule;
use Plugin\Workflow\Persistence\WorkflowRun;

/**
 * Admin → Tự động hoá → Lượt chạy: lọc, chi tiết từng bước, chạy lại (lượt lỗi, tiếp từ bước lỗi), huỷ (lượt đang chờ).
 */
final class RunController
{
    public function index(Request $request, OrderReader $orders, Customers $customers, PhoneNumberPolicy $phones): Response
    {
        Gate::authorize('workflow.view');
        $filters = $request->validate([
            'rule' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(WorkflowRun::STATUSES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'order' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);
        $orderId = filled($filters['order'] ?? null) ? ($orders->findByNumber(trim((string) $filters['order']))->id ?? 0) : null;
        $phone = filled($filters['phone'] ?? null) ? $phones->normalize((string) $filters['phone']) : null;
        $customerId = filled($filters['phone'] ?? null) ? ($phone === null ? 0 : ($customers->idByPhone($phone) ?? 0)) : null;

        $runs = WorkflowRun::query()->with('rule:id,name')
            ->when($filters['rule'] ?? null, fn (Builder $query, mixed $rule) => $query->where('rule_id', (int) $rule))
            ->when($filters['status'] ?? null, fn (Builder $query, mixed $status) => $query->where('status', $status))
            ->when($filters['from'] ?? null, fn (Builder $query, mixed $from) => $query->where('created_at', '>=', StoreClock::fromInput($from.'T00:00')))
            ->when($filters['to'] ?? null, fn (Builder $query, mixed $to) => $query->where('created_at', '<', StoreClock::fromInput($to.'T00:00')->addDay()))
            ->when($orderId !== null, fn (Builder $query) => $query->where('order_id', $orderId))
            ->when($customerId !== null, fn (Builder $query) => $query->where('customer_id', $customerId))
            ->orderByDesc('id')->paginate(ListPage::perPage($request))->withQueryString();
        $numbers = $orders->numbers(array_values(array_unique(array_filter($runs->getCollection()->pluck('order_id')->all()))));

        return Inertia::render('Workflow::Runs', [
            'runs' => $runs->through(fn (WorkflowRun $run): array => [
                'id' => $run->id,
                'rule' => $run->rule?->name,
                'rule_url' => $run->rule === null ? null : route('admin.plugins.vani-workflow.edit', $run->rule_id),
                'trigger' => __("vani-workflow::texts.triggers.{$run->trigger}"),
                'status' => $run->status,
                'status_label' => __("vani-workflow::texts.statuses.{$run->status}"),
                'order_number' => $run->order_id === null ? null : ($numbers[$run->order_id] ?? '#'.$run->order_id),
                'order_url' => $run->order_id === null ? null : route('admin.orders.orders.show', ['order' => $run->order_id]),
                'customer_url' => $run->customer_id === null ? null : route('admin.customers.show', ['customer' => $run->customer_id]),
                'due_at' => StoreClock::format($run->due_at),
                'created_at' => StoreClock::format($run->created_at),
                'attempts' => $run->attempts,
                'last_error' => $run->last_error,
                'log' => array_map(fn (array $entry): array => [
                    'step' => $entry['type'] === 'run' ? null : __("vani-workflow::texts.steps.{$entry['type']}"),
                    'result' => __("vani-workflow::texts.results.{$entry['result']}"),
                    'note' => $this->note($entry),
                    'at' => StoreClock::format(Carbon::parse($entry['at'])),
                ], $run->log ?? []),
            ])->items(),
            'pagination' => ListPage::props($runs),
            'filters' => ['rule' => $filters['rule'] ?? null, 'status' => $filters['status'] ?? null, 'from' => $filters['from'] ?? null,
                'to' => $filters['to'] ?? null, 'order' => $filters['order'] ?? '', 'phone' => $filters['phone'] ?? ''],
            'rules' => WorkflowRule::query()->orderBy('name')->get(['id', 'name'])->map(fn (WorkflowRule $rule): array => ['value' => $rule->id, 'label' => $rule->name])->all(),
            'statuses' => array_map(fn (string $status): array => ['value' => $status, 'label' => __("vani-workflow::texts.statuses.{$status}")], WorkflowRun::STATUSES),
            'urls' => ['index' => route('admin.plugins.vani-workflow.runs.index'),
                'retry' => route('admin.plugins.vani-workflow.runs.retry'), 'cancel' => route('admin.plugins.vani-workflow.runs.cancel')],
            'can' => ['manage' => Gate::allows('workflow.manage')],
        ]);
    }

    /** Chạy lại lượt lỗi: tiếp từ bước lỗi (tin đã gửi có khoá idempotency, không gửi lại). */
    public function retry(Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('workflow.manage');
        $ids = $this->ids($request);
        $runs = WorkflowRun::query()->whereIn('id', $ids)->where('status', WorkflowRun::FAILED)->pluck('id')->all();
        WorkflowRun::query()->whereIn('id', $runs)->update(['status' => WorkflowRun::PENDING, 'attempts' => 0, 'due_at' => now()->addMinutes(2), 'updated_at' => now()]);
        foreach ($runs as $id) {
            ProcessRun::dispatch((int) $id)->afterCommit();
        }
        $audit->record('workflow.runs.retried', 'workflow_run', null, ['ids' => $runs]);

        return back()->with('success', __('vani-workflow::texts.runs_retried', ['count' => count($runs)]));
    }

    public function cancel(Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('workflow.manage');
        $ids = $this->ids($request);
        $runs = WorkflowRun::query()->whereIn('id', $ids)->whereIn('status', WorkflowRun::OPEN)->pluck('id')->all();
        WorkflowRun::query()->whereIn('id', $runs)->whereIn('status', WorkflowRun::OPEN)
            ->update(['status' => WorkflowRun::CANCELLED, 'due_at' => null, 'updated_at' => now()]);
        $audit->record('workflow.runs.cancelled', 'workflow_run', null, ['ids' => $runs]);

        return back()->with('success', __('vani-workflow::texts.runs_cancelled', ['count' => count($runs)]));
    }

    /**
     * @return list<int>
     */
    private function ids(Request $request): array
    {
        return array_map('intval', $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer']])['ids']);
    }

    /**
     * @param  array{type: string, result: string, note: string|null}  $entry
     */
    private function note(array $entry): ?string
    {
        $note = $entry['note'];
        if ($note === null || $note === '') {
            return null;
        }

        return match ($entry['result']) {
            'conditions', 'recheck' => implode(', ', array_map(fn (string $type): string => __("vani-workflow::texts.conditions.{$type}"), explode(',', $note))),
            'skipped', 'cancelled', 'expired' => __("vani-workflow::texts.skip.{$note}"),
            'waiting' => __('vani-workflow::texts.wait_hours', ['hours' => $note]),
            default => Lang::has("vani-workflow::texts.skip.{$note}") ? __("vani-workflow::texts.skip.{$note}") : $note,
        };
    }
}
