<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Promotion\Contracts\VoucherPromotions;
use Modules\Shared\Support\StoreLocale;
use Plugin\Workflow\Domain\Conditions;
use Plugin\Workflow\Domain\Steps;
use Plugin\Workflow\Domain\Triggers;
use Plugin\Workflow\Persistence\WorkflowRule;
use Plugin\Workflow\Persistence\WorkflowRun;

/**
 * Lưu luật (khoá lạc quan, audit). Tắt luật huỷ lượt đang chờ (spec §6). Luật đang bật phải đủ cấu hình; luật tắt được
 * lưu nháp (mẫu chưa chọn khuyến mãi/nhóm).
 */
final class RuleService
{
    public const int MAX_CONDITIONS = 10;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CustomerSegments $segments,
        private readonly VoucherPromotions $promotions,
        private readonly NotificationTypes $types,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function save(array $input, ?WorkflowRule $rule = null, ?int $lockVersion = null): WorkflowRule
    {
        $data = $this->validated($input);

        $rule = DB::transaction(function () use ($data, $rule, $lockVersion): WorkflowRule {
            if ($rule === null) {
                $rule = WorkflowRule::query()->create($data)->refresh();
                $this->audit->record('workflow.rule.created', 'workflow_rule', $rule->id, ['name' => $rule->name, 'trigger' => $rule->trigger, 'active' => $rule->active]);

                return $rule;
            }
            if (WorkflowRule::query()->whereKey($rule->id)->where('lock_version', (int) $lockVersion)->increment('lock_version') === 0) {
                throw ValidationException::withMessages(['lock_version' => __('vani-workflow::texts.stale')]);
            }
            $rule->refresh();
            [$wasActive, $oldTrigger] = [$rule->active, $rule->trigger];
            $rule->fill($data)->save();
            // Tắt luật, hoặc đổi sự kiện kích hoạt (lượt đang chờ gắn với chủ thể của sự kiện cũ) → huỷ lượt đang mở.
            if (($wasActive && ! $rule->active) || $oldTrigger !== $rule->trigger) {
                $this->cancelOpenRuns($rule);
            }
            $this->audit->record('workflow.rule.updated', 'workflow_rule', $rule->id, ['name' => $rule->name, 'trigger' => $rule->trigger, 'active' => $rule->active]);

            return $rule;
        });
        $this->types->refresh();

        return $rule;
    }

    public function setActive(WorkflowRule $rule, bool $active): void
    {
        if ($active) {
            // Bật = luật phải đủ cấu hình (mẫu tạo ra ở trạng thái tắt, có thể chưa chọn khuyến mãi/nhóm).
            $this->validated([...$rule->only(['name', 'trigger', 'conditions', 'actions', 'run_limit']), 'active' => true]);
        }
        DB::transaction(function () use ($rule, $active): void {
            $rule->forceFill(['active' => $active, 'lock_version' => $rule->lock_version + 1])->save();
            if (! $active) {
                $this->cancelOpenRuns($rule);
            }
            $this->audit->record($active ? 'workflow.rule.enabled' : 'workflow.rule.disabled', 'workflow_rule', $rule->id, ['name' => $rule->name]);
        });
    }

    public function delete(WorkflowRule $rule): void
    {
        DB::transaction(function () use ($rule): void {
            $this->audit->record('workflow.rule.deleted', 'workflow_rule', $rule->id, ['name' => $rule->name]);
            $rule->delete(); // lượt chạy xoá theo (cascade)
        });
        $this->types->refresh();
    }

    /** Khoá tạo luật mẫu: kiểm "đã có" rồi mới tạo → hai lần bấm đồng thời không tạo trùng. */
    public const string TEMPLATES_LOCK = 'vani-workflow:templates';

    /**
     * Tạo 5 luật mẫu (spec §1, D4) ở trạng thái tắt; mẫu đã tạo thì bỏ qua. Trả số luật đã tạo.
     *
     * @throws LockTimeoutException khi lần tạo khác giữ khoá quá 10 giây
     */
    public function createTemplates(): int
    {
        return Cache::lock(self::TEMPLATES_LOCK, 30)->block(10, fn (): int => $this->createMissingTemplates());
    }

    private function createMissingTemplates(): int
    {
        $existing = WorkflowRule::query()->whereNotNull('template')->pluck('template')->all();
        $created = 0;
        foreach (RuleTemplates::all() as $code => $template) {
            if (in_array($code, $existing, true)) {
                continue;
            }
            $rule = WorkflowRule::query()->create([...$template, 'template' => $code, 'active' => false,
                'name' => __("vani-workflow::texts.templates.{$code}.name", [], StoreLocale::default())]);
            $this->audit->record('workflow.rule.created', 'workflow_rule', $rule->id, ['name' => $rule->name, 'template' => $code]);
            $created++;
        }
        $this->types->refresh();

        return $created;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{name: string, trigger: string, conditions: list<array{type: string, value: mixed}>, actions: list<array{id: string, type: string, config: array<string, mixed>}>, run_limit: string, active: bool}
     */
    public function validated(array $input): array
    {
        $base = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'trigger' => ['required', Rule::in(Triggers::codes())],
            'run_limit' => ['required', Rule::in(WorkflowRule::RUN_LIMITS)],
            'active' => ['boolean'],
            'conditions' => ['present', 'array', 'max:'.self::MAX_CONDITIONS],
            'conditions.*.type' => ['required', 'string'],
            'actions' => ['required', 'array', 'min:1', 'max:'.WorkflowRule::MAX_STEPS],
            'actions.*.type' => ['required', Rule::in(Steps::types())],
            'actions.*.id' => ['nullable', 'string', 'size:26'],
            'actions.*.config' => ['nullable', 'array'],
        ], [], $this->attributes())->validate();

        $trigger = (string) $base['trigger'];
        $active = (bool) ($base['active'] ?? false);
        $errors = [];
        $groupIds = array_column($this->segments->groups(), 'id');

        $conditions = [];
        $raw = array_values(is_array($input['conditions'] ?? null) ? $input['conditions'] : []);
        foreach (array_values($base['conditions']) as $index => $condition) {
            $type = (string) $condition['type'];
            if (! Conditions::allowed($type, $trigger)) {
                $errors["conditions.{$index}.type"] = __('vani-workflow::texts.errors.condition_not_allowed');

                continue;
            }
            [$value, $error] = $this->conditionValue(Conditions::ALL[$type]['input'], $raw[$index]['value'] ?? null, $groupIds);
            if ($error !== null) {
                $errors["conditions.{$index}.value"] = $error;
            }
            $conditions[] = ['type' => $type, 'value' => $value];
        }

        $actions = [];
        $ids = [];
        $steps = array_values($base['actions']);
        foreach ($steps as $index => $step) {
            $type = (string) $step['type'];
            $id = isset($step['id']) && preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', strtoupper((string) $step['id'])) === 1 ? strtoupper((string) $step['id']) : (string) Str::ulid();
            if (in_array($id, $ids, true)) {
                $id = (string) Str::ulid();
            }
            $ids[] = $id;
            if (! Steps::allowed($type, $trigger)) {
                $errors["actions.{$index}.type"] = __('vani-workflow::texts.errors.step_not_allowed');
            }
            if ($type === Steps::WAIT && $index === count($steps) - 1) {
                $errors["actions.{$index}.type"] = __('vani-workflow::texts.errors.wait_last');
            }
            [$config, $stepErrors] = $this->stepConfig($type, is_array($step['config'] ?? null) ? $step['config'] : [], $groupIds, $active);
            foreach ($stepErrors as $field => $message) {
                $errors["actions.{$index}.config.{$field}"] = $message;
            }
            $actions[] = ['id' => $id, 'type' => $type, 'config' => $config];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['name' => trim((string) $base['name']), 'trigger' => $trigger, 'conditions' => $conditions, 'actions' => $actions,
            'run_limit' => (string) $base['run_limit'], 'active' => $active];
    }

    /**
     * @param  list<int>  $groupIds
     * @return array{0: mixed, 1: string|null}
     */
    private function conditionValue(string $input, mixed $value, array $groupIds): array
    {
        $invalid = __('vani-workflow::texts.errors.value_required');

        return match ($input) {
            'money' => is_numeric($value) && (int) $value >= 0 ? [(int) $value, null] : [null, $invalid],
            'number' => is_numeric($value) && (int) $value >= 1 ? [(int) $value, null] : [null, $invalid],
            'flag' => [null, null],
            'list' => ($list = $this->strings($value)) !== [] ? [$list, null] : [[], $invalid],
            'categories', 'brands' => ($ids = $this->ints($value)) !== [] ? [$ids, null] : [[], $invalid],
            'group' => in_array((int) $value, $groupIds, true) ? [(int) $value, null] : [is_numeric($value) ? (int) $value : null, __('vani-workflow::texts.errors.group_missing')],
            'tag' => ConditionChecker::tag((string) $value) !== '' ? [trim((string) $value), null] : [null, $invalid],
            default => [null, $invalid],
        };
    }

    /**
     * Bước của luật đang tắt được lưu thiếu khuyến mãi/nhóm (nháp); bật thì phải đủ.
     *
     * @param  array<string, mixed>  $config
     * @param  list<int>  $groupIds
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function stepConfig(string $type, array $config, array $groupIds, bool $active): array
    {
        $required = __('vani-workflow::texts.errors.value_required');
        $errors = [];
        $clean = match ($type) {
            Steps::NOTIFY => ['category' => ($config['category'] ?? null) === NotificationRequest::MARKETING ? NotificationRequest::MARKETING : NotificationRequest::TRANSACTIONAL],
            Steps::ISSUE_VOUCHER => [
                'promotion_id' => is_numeric($config['promotion_id'] ?? null) ? (int) $config['promotion_id'] : null,
                'prefix' => strtoupper(trim((string) ($config['prefix'] ?? ''))),
                'valid_days' => (int) ($config['valid_days'] ?? 30),
            ],
            Steps::TAG, Steps::UNTAG => ['tag' => trim((string) ($config['tag'] ?? ''))],
            Steps::ASSIGN_GROUP => ['group_id' => is_numeric($config['group_id'] ?? null) ? (int) $config['group_id'] : null],
            Steps::CUSTOMER_NOTE, Steps::ORDER_NOTE => ['note' => trim((string) ($config['note'] ?? ''))],
            Steps::WAIT => ['hours' => (int) ($config['hours'] ?? 0)],
            default => [],
        };

        if ($type === Steps::ISSUE_VOUCHER) {
            if (preg_match('/^[A-Z0-9]{0,12}$/', $clean['prefix']) !== 1) {
                $errors['prefix'] = __('vani-workflow::texts.errors.prefix');
            }
            if ($clean['valid_days'] < 1 || $clean['valid_days'] > 365) {
                $errors['valid_days'] = __('vani-workflow::texts.errors.valid_days');
            }
            if ($clean['promotion_id'] === null ? $active : ! ($this->promotions->find($clean['promotion_id'], now()->getTimestamp())->usable ?? false)) {
                $errors['promotion_id'] = __('vani-workflow::texts.errors.promotion_unavailable');
            }
        }
        if (in_array($type, [Steps::TAG, Steps::UNTAG], true) && ConditionChecker::tag($clean['tag']) === '') {
            $errors['tag'] = $required;
        }
        if ($type === Steps::ASSIGN_GROUP && ($clean['group_id'] === null ? $active : ! in_array($clean['group_id'], $groupIds, true))) {
            $errors['group_id'] = __('vani-workflow::texts.errors.group_missing');
        }
        if (in_array($type, [Steps::CUSTOMER_NOTE, Steps::ORDER_NOTE], true) && ($clean['note'] === '' || mb_strlen($clean['note']) > 500)) {
            $errors['note'] = $required;
        }
        if ($type === Steps::WAIT && ($clean['hours'] < Steps::MIN_WAIT_HOURS || $clean['hours'] > Steps::MAX_WAIT_HOURS)) {
            $errors['hours'] = __('vani-workflow::texts.errors.wait_range');
        }

        return [$clean, $errors];
    }

    private function cancelOpenRuns(WorkflowRule $rule): void
    {
        WorkflowRun::query()->where('rule_id', $rule->id)->whereIn('status', WorkflowRun::OPEN)
            ->update(['status' => WorkflowRun::CANCELLED, 'due_at' => null, 'updated_at' => now()]);
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        return array_values(array_unique(array_filter(array_map(fn (mixed $item): string => trim((string) $item), is_array($value) ? $value : []), fn (string $item): bool => $item !== '')));
    }

    /**
     * @return list<int>
     */
    private function ints(mixed $value): array
    {
        return array_values(array_unique(array_filter(array_map('intval', is_array($value) ? $value : []), fn (int $id): bool => $id > 0)));
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return ['name' => __('vani-workflow::texts.attributes.name'), 'trigger' => __('vani-workflow::texts.attributes.trigger'), 'actions' => __('vani-workflow::texts.attributes.actions')];
    }
}
