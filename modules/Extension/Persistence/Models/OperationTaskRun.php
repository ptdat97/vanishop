<?php

declare(strict_types=1);

namespace Modules\Extension\Persistence\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Một lượt chạy tác vụ vận hành được giữ lại để xem lịch sử (lỗi, chạy tay, tác vụ chạy từ hằng giờ trở lên).
 *
 * @property int $id
 * @property string $task_key
 * @property string $trigger
 * @property int|null $staff_id
 * @property string $status
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property int|null $duration_ms
 * @property int|null $exit_code
 * @property string|null $output
 * @property string|null $error
 */
final class OperationTaskRun extends Model
{
    use MassPrunable;

    protected $table = 'operation_task_runs';

    public $timestamps = false;

    protected $fillable = ['task_key', 'trigger', 'staff_id', 'status', 'started_at', 'finished_at', 'duration_ms', 'exit_code', 'output', 'error'];

    protected function casts(): array
    {
        return [
            'staff_id' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'duration_ms' => 'integer',
            'exit_code' => 'integer',
        ];
    }

    /** Số ngày giữ lịch sử lượt chạy (trạng thái lượt gần nhất của mỗi tác vụ ở `operation_task_states`, không bị xoá). */
    public const int RETENTION_DAYS = 30;

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('started_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}
