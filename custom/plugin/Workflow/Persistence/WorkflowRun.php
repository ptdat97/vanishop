<?php

declare(strict_types=1);

namespace Plugin\Workflow\Persistence;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Một lượt chạy của luật cho một đối tượng. `dedupe_key` duy nhất theo giới hạn số lần của luật.
 *
 * @property int $id
 * @property int $rule_id
 * @property int $rule_version
 * @property string $trigger
 * @property int|null $order_id
 * @property int|null $customer_id
 * @property int|null $shipment_id
 * @property array<string, scalar|null>|null $subject
 * @property string $dedupe_key
 * @property string $status
 * @property string|null $step
 * @property Carbon|null $due_at
 * @property Carbon|null $locked_at
 * @property int $attempts
 * @property string|null $last_error
 * @property list<array{step: string|null, type: string, result: string, note: string|null, at: string}>|null $log
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class WorkflowRun extends Model
{
    use MassPrunable;

    public const string PENDING = 'pending';

    public const string RUNNING = 'running';

    public const string WAITING = 'waiting';

    public const string DONE = 'done';

    public const string SKIPPED = 'skipped';

    public const string FAILED = 'failed';

    public const string EXPIRED = 'expired';

    public const string CANCELLED = 'cancelled';

    public const array STATUSES = [self::PENDING, self::RUNNING, self::WAITING, self::DONE, self::SKIPPED, self::FAILED, self::EXPIRED, self::CANCELLED];

    /** Lượt còn việc phải làm (huỷ được). */
    public const array OPEN = [self::PENDING, self::WAITING];

    protected $table = 'plg_workflow_runs';

    protected $fillable = ['rule_id', 'rule_version', 'trigger', 'order_id', 'customer_id', 'shipment_id', 'subject', 'dedupe_key', 'status',
        'step', 'due_at', 'locked_at', 'attempts', 'last_error', 'log'];

    protected function casts(): array
    {
        return ['subject' => 'array', 'log' => 'array', 'due_at' => 'datetime', 'locked_at' => 'datetime', 'attempts' => 'integer', 'rule_version' => 'integer'];
    }

    /**
     * @return BelongsTo<WorkflowRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(WorkflowRule::class, 'rule_id');
    }

    /** Lượt xong / bỏ qua / hết hạn / huỷ giữ 90 ngày; lượt lỗi giữ đến khi xử lý (spec §6). */
    public const int KEEP_DAYS = 90;

    /**
     * Lượt mang khoá theo khách được giữ: xoá đi thì luật "mỗi khách một lần" chạy lại (L131). Lượt đã trả khoá
     * (`|skipped:`) thì dọn như thường.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()
            ->whereIn('status', [self::DONE, self::SKIPPED, self::EXPIRED, self::CANCELLED])
            ->where('updated_at', '<', now()->subDays(self::KEEP_DAYS))
            ->where(fn (Builder $query) => $query->where('dedupe_key', 'not like', 'rule:%|customer:%')->orWhere('dedupe_key', 'like', '%|skipped:%'));
    }
}
