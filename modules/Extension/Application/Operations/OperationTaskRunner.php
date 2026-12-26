<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Modules\Extension\Persistence\Models\OperationTaskState;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Contracts\Data\OperationTask;

/**
 * "Chạy ngay" một hoặc nhiều tác vụ vận hành: tác vụ ngắn (`RUN_NOW`) chạy luôn trong request, tác vụ khác xếp vào queue
 * (RunOperationTaskJob); ghi nhật ký thao tác. Bỏ qua tác vụ không cho chạy tay và tác vụ đang chờ/đang chạy — bấm hai lần
 * không chạy hai lượt; lượt chờ/chạy đã treo hoặc đã chết thì cho chạy lại.
 */
final class OperationTaskRunner
{
    public const int MAX_SELECTION = 50;

    public function __construct(
        private readonly OperationTaskOverview $overview,
        private readonly OperationRunRecorder $recorder,
        private readonly OperationTaskExecutor $executor,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Nhãn tác vụ theo kết quả: `succeeded`/`failed` (đã chạy xong trong request), `queued` (đã xếp hàng đợi), `skipped`.
     *
     * @param  list<string>  $keys
     * @return array{succeeded: list<string>, failed: list<string>, queued: list<string>, skipped: list<string>}
     */
    public function run(array $keys, ?int $staffId): array
    {
        $result = ['succeeded' => [], 'failed' => [], 'queued' => [], 'skipped' => []];
        $states = OperationTaskState::query()->whereIn('task_key', $keys)->get()->keyBy('task_key');
        foreach ($keys as $key) {
            $task = $this->overview->find($key);
            if ($task === null || ! $task->runnable || in_array($this->overview->status($task, $states->get($key)), ['queued', 'running'], true)) {
                $result['skipped'][] = $task === null ? $key : (string) __($task->label);

                continue;
            }
            if ($task->run !== OperationTask::RUN_NOW && ! $this->recorder->claimQueued($task, $staffId)) {
                $result['skipped'][] = (string) __($task->label);

                continue;
            }
            $this->audit->record('operations.task_run', 'operation_task', $task->key, ['command' => $task->manualCommand, 'run' => $task->run]);
            if ($task->run === OperationTask::RUN_NOW) {
                $outcome = $this->executor->execute($task, $staffId);
                $result[$outcome === OperationRunRecorder::SUCCEEDED ? 'succeeded' : ($outcome === OperationRunRecorder::SKIPPED ? 'skipped' : 'failed')][] = (string) __($task->label);

                continue;
            }
            RunOperationTaskJob::dispatch($task->key, $staffId);
            $result['queued'][] = (string) __($task->label);
        }

        return $result;
    }
}
