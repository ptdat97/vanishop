<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Closure;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\AuditLogger;
use Plugin\Workflow\Jobs\ProcessRun;
use Plugin\Workflow\Persistence\WorkflowRun;

/** Can thiệp vào lượt đã ghi: chạy lại, huỷ, theo hồ sơ khách bị ẩn danh hoặc gộp. */
final class RunAdministration
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Chạy lại lượt lỗi: tiếp từ bước lỗi (tin đã gửi có khoá idempotency, không gửi lại).
     *
     * @param  list<int>  $ids
     * @return array{done: int, skipped: list<WorkflowRun>, missing: list<int>}
     */
    public function retry(array $ids): array
    {
        return $this->change($ids, [WorkflowRun::FAILED], 'workflow.runs.retried',
            ['status' => WorkflowRun::PENDING, 'attempts' => 0, 'due_at' => now()->addMinutes(2)],
            function (array $changed): void {
                foreach ($changed as $id) {
                    ProcessRun::dispatch($id)->afterCommit();
                }
            });
    }

    /**
     * @param  list<int>  $ids
     * @return array{done: int, skipped: list<WorkflowRun>, missing: list<int>}
     */
    public function cancel(array $ids): array
    {
        return $this->change($ids, WorkflowRun::OPEN, 'workflow.runs.cancelled', ['status' => WorkflowRun::CANCELLED, 'due_at' => null]);
    }

    /**
     * Đổi các lượt đang ở trạng thái cho phép; lượt khác trả về nguyên trạng để báo lý do. Khoá dòng khi đọc: lượt vừa được
     * bộ xử lý nhận thì tính là bị bỏ qua, không ghi đè.
     *
     * @param  list<int>  $ids
     * @param  list<string>  $from
     * @param  array<string, mixed>  $values
     * @param  (Closure(list<int>): void)|null  $after
     * @return array{done: int, skipped: list<WorkflowRun>, missing: list<int>}
     */
    private function change(array $ids, array $from, string $action, array $values, ?Closure $after = null): array
    {
        return DB::transaction(function () use ($ids, $from, $action, $values, $after): array {
            $runs = WorkflowRun::query()->with('rule')->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            [$eligible, $skipped] = $runs->partition(fn (WorkflowRun $run): bool => in_array($run->status, $from, true));
            $changed = array_values($eligible->modelKeys());
            WorkflowRun::query()->whereKey($changed)->update([...$values, 'updated_at' => now()]);
            if ($after !== null) {
                $after($changed);
            }
            $this->audit->record($action, 'workflow_run', null, ['ids' => $changed]);

            return ['done' => count($changed), 'skipped' => array_values($skipped->all()), 'missing' => array_values(array_diff($ids, $runs->modelKeys()))];
        });
    }

    public function cancelOfCustomer(int $customerId): void
    {
        WorkflowRun::query()->where('customer_id', $customerId)->whereIn('status', WorkflowRun::OPEN)
            ->update(['status' => WorkflowRun::CANCELLED, 'due_at' => null, 'updated_at' => now()]);
    }

    /**
     * Chuyển lượt chạy và khoá "mỗi khách một lần" sang hồ sơ được giữ. Hồ sơ giữ đã có khoá của cùng luật thì giữ khoá cũ
     * (đã chạy cho hồ sơ giữ) — không bao giờ mở thêm lượt.
     */
    public function moveCustomer(int $sourceId, int $targetId): void
    {
        DB::transaction(function () use ($sourceId, $targetId): void {
            $suffix = "|customer:{$sourceId}";
            $runs = WorkflowRun::query()->where('customer_id', $sourceId)->lockForUpdate()->get(['id', 'dedupe_key']);
            foreach ($runs as $run) {
                $values = ['customer_id' => $targetId, 'updated_at' => now()];
                if (str_ends_with($run->dedupe_key, $suffix)) {
                    $target = substr($run->dedupe_key, 0, -strlen($suffix))."|customer:{$targetId}";
                    if (! WorkflowRun::query()->where('dedupe_key', $target)->exists()) {
                        $values['dedupe_key'] = $target;
                    }
                }
                WorkflowRun::query()->whereKey($run->id)->update($values);
            }
        });
    }
}
