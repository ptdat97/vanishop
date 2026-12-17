<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Modules\Extension\Persistence\Models\OperationTaskState;
use Modules\Identity\Contracts\AuditLogger;

/**
 * "Chạy ngay" một hoặc nhiều tác vụ vận hành: xếp vào queue (RunOperationTaskJob), ghi nhật ký thao tác. Bỏ qua tác vụ không
 * cho chạy tay và tác vụ đang chờ/đang chạy — bấm hai lần không chạy hai lượt; lượt chờ/chạy đã treo quá lâu thì cho chạy lại.
 */
final class OperationTaskRunner
{
    public const int MAX_SELECTION = 50;

    public function __construct(
        private readonly OperationTaskOverview $overview,
        private readonly OperationRunRecorder $recorder,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<string>  $keys
     * @return array{queued: list<string>, skipped: list<string>}
     */
    public function queue(array $keys, ?int $staffId): array
    {
        $result = ['queued' => [], 'skipped' => []];
        $states = OperationTaskState::query()->whereIn('task_key', $keys)->get()->keyBy('task_key');
        foreach ($keys as $key) {
            $task = $this->overview->find($key);
            if ($task === null || ! $task->runnable || in_array($this->overview->status($task, $states->get($key)), ['queued', 'running'], true)) {
                $result['skipped'][] = $task === null ? $key : (string) __($task->label);

                continue;
            }
            $this->recorder->markQueued($task, $staffId);
            RunOperationTaskJob::dispatch($task->key, $staffId);
            $this->audit->record('operations.task_queued', 'operation_task', $task->key, ['command' => $task->manualCommand]);
            $result['queued'][] = (string) __($task->label);
        }

        return $result;
    }
}
