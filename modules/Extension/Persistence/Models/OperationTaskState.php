<?php

declare(strict_types=1);

namespace Modules\Extension\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Lượt chạy gần nhất của một tác vụ vận hành (một dòng mỗi tác vụ).
 *
 * @property string $task_key
 * @property string|null $status
 * @property string|null $trigger
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property int|null $duration_ms
 * @property int|null $exit_code
 * @property string|null $error
 * @property int|null $pid tiến trình của lượt đang chạy
 * @property string|null $host máy chủ chạy tiến trình đó
 * @property Carbon|null $last_succeeded_at
 * @property Carbon|null $last_failed_at
 * @property Carbon|null $queued_at
 * @property int|null $queued_by
 */
final class OperationTaskState extends Model
{
    protected $table = 'operation_task_states';

    protected $primaryKey = 'task_key';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['task_key', 'status', 'trigger', 'started_at', 'finished_at', 'duration_ms', 'exit_code', 'error', 'pid', 'host', 'last_succeeded_at', 'last_failed_at', 'queued_at', 'queued_by'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'duration_ms' => 'integer',
            'exit_code' => 'integer',
            'pid' => 'integer',
            'last_succeeded_at' => 'datetime',
            'last_failed_at' => 'datetime',
            'queued_at' => 'datetime',
            'queued_by' => 'integer',
        ];
    }
}
