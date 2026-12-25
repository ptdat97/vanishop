<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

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
     * @return int số lượt chạy lại
     */
    public function retry(array $ids): int
    {
        $runs = WorkflowRun::query()->whereIn('id', $ids)->where('status', WorkflowRun::FAILED)->pluck('id')->all();
        WorkflowRun::query()->whereIn('id', $runs)->update(['status' => WorkflowRun::PENDING, 'attempts' => 0, 'due_at' => now()->addMinutes(2), 'updated_at' => now()]);
        foreach ($runs as $id) {
            ProcessRun::dispatch((int) $id)->afterCommit();
        }
        $this->audit->record('workflow.runs.retried', 'workflow_run', null, ['ids' => $runs]);

        return count($runs);
    }

    /**
     * @param  list<int>  $ids
     * @return int số lượt đã huỷ
     */
    public function cancel(array $ids): int
    {
        $runs = WorkflowRun::query()->whereIn('id', $ids)->whereIn('status', WorkflowRun::OPEN)->pluck('id')->all();
        WorkflowRun::query()->whereIn('id', $runs)->whereIn('status', WorkflowRun::OPEN)
            ->update(['status' => WorkflowRun::CANCELLED, 'due_at' => null, 'updated_at' => now()]);
        $this->audit->record('workflow.runs.cancelled', 'workflow_run', null, ['ids' => $runs]);

        return count($runs);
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
