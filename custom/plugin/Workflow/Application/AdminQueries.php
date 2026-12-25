<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Shared\Support\StoreClock;
use Plugin\Workflow\Persistence\WorkflowRule;
use Plugin\Workflow\Persistence\WorkflowRun;

/** Truy vấn đọc cho màn hình Admin → Tự động hoá — controller không tự truy vấn (D4, R9). */
final class AdminQueries
{
    /**
     * @param  array{rule?: int|string|null, status?: string|null, from?: string|null, to?: string|null}  $filters  `from`, `to`: ngày theo giờ cửa hàng
     * @return LengthAwarePaginator<int, WorkflowRun>
     */
    public function runs(array $filters, ?int $orderId, ?int $customerId, int $perPage): LengthAwarePaginator
    {
        return WorkflowRun::query()->with('rule:id,name')
            ->when($filters['rule'] ?? null, fn (Builder $query, mixed $rule) => $query->where('rule_id', (int) $rule))
            ->when($filters['status'] ?? null, fn (Builder $query, mixed $status) => $query->where('status', $status))
            ->when($filters['from'] ?? null, fn (Builder $query, mixed $from) => $query->where('created_at', '>=', StoreClock::fromInput($from.'T00:00')))
            ->when($filters['to'] ?? null, fn (Builder $query, mixed $to) => $query->where('created_at', '<', StoreClock::fromInput($to.'T00:00')->addDay()))
            ->when($orderId !== null, fn (Builder $query) => $query->where('order_id', $orderId))
            ->when($customerId !== null, fn (Builder $query) => $query->where('customer_id', $customerId))
            ->orderByDesc('id')->paginate($perPage)->withQueryString();
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    public function ruleOptions(): array
    {
        return array_values(WorkflowRule::query()->orderBy('name')->get(['id', 'name'])->map(fn (WorkflowRule $rule): array => ['value' => $rule->id, 'label' => $rule->name])->all());
    }

    /**
     * @return Collection<int, WorkflowRule>
     */
    public function rules(): Collection
    {
        return WorkflowRule::query()->orderByDesc('id')->get();
    }

    /**
     * Số lượt của từng luật: `failed`, `open` tính mọi thời điểm; `recent` tính từ `$since`.
     *
     * @return array<int, array{recent: int, failed: int, open: int}>
     */
    public function runStats(DateTimeInterface $since): array
    {
        $stats = [];
        $counts = WorkflowRun::query()->toBase()->selectRaw('rule_id, status, count(*) as total')
            ->whereIn('status', [WorkflowRun::FAILED, ...WorkflowRun::OPEN])->groupBy('rule_id', 'status')->get();
        foreach ($counts as $row) {
            $stats[$row->rule_id] ??= ['recent' => 0, 'failed' => 0, 'open' => 0];
            $stats[$row->rule_id][$row->status === WorkflowRun::FAILED ? 'failed' : 'open'] += (int) $row->total;
        }
        foreach (WorkflowRun::query()->toBase()->selectRaw('rule_id, count(*) as total')->where('created_at', '>=', $since)->groupBy('rule_id')->pluck('total', 'rule_id') as $ruleId => $total) {
            $stats[$ruleId] ??= ['recent' => 0, 'failed' => 0, 'open' => 0];
            $stats[$ruleId]['recent'] = (int) $total;
        }

        return $stats;
    }

    public function openRuns(int $ruleId): int
    {
        return WorkflowRun::query()->where('rule_id', $ruleId)->whereIn('status', WorkflowRun::OPEN)->count();
    }
}
