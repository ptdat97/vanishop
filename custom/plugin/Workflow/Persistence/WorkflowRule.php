<?php

declare(strict_types=1);

namespace Plugin\Workflow\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Luật "Khi · Nếu · Thì".
 *
 * @property int $id
 * @property string $name
 * @property string $trigger
 * @property list<array{type: string, value: mixed}> $conditions
 * @property list<array{id: string, type: string, config: array<string, mixed>}> $actions
 * @property string $run_limit
 * @property bool $active
 * @property string|null $template
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class WorkflowRule extends Model
{
    public const string PER_SUBJECT = 'per_subject';

    public const string PER_CUSTOMER = 'per_customer';

    public const string PER_EVENT = 'per_event';

    public const array RUN_LIMITS = [self::PER_SUBJECT, self::PER_CUSTOMER, self::PER_EVENT];

    public const int MAX_STEPS = 5;

    protected $table = 'plg_workflow_rules';

    protected $fillable = ['name', 'trigger', 'conditions', 'actions', 'run_limit', 'active', 'template', 'lock_version'];

    protected function casts(): array
    {
        return ['conditions' => 'array', 'actions' => 'array', 'active' => 'boolean', 'lock_version' => 'integer'];
    }

    /**
     * @return HasMany<WorkflowRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(WorkflowRun::class, 'rule_id');
    }

    /**
     * Vị trí bước theo ULID; không còn → null.
     */
    public function stepIndex(string $stepId): ?int
    {
        foreach ($this->actions as $index => $action) {
            if ($action['id'] === $stepId) {
                return $index;
            }
        }

        return null;
    }
}
