<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Customer\Contracts\Customers;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Promotion\Contracts\VoucherPromotions;
use Modules\Shared\Contracts\PhoneNumberPolicy;
use Modules\Shared\Support\StoreLocale;
use Plugin\Workflow\Domain\Steps;
use Plugin\Workflow\Domain\Triggers;
use Plugin\Workflow\Persistence\WorkflowRule;

/**
 * Chỉ đọc: cảnh báo luật trỏ tới dữ liệu đã xoá (spec §4, §7.1) và "Thử luật" (spec §7.2 — không ghi gì).
 */
final class RuleInspector
{
    public function __construct(
        private readonly CustomerSegments $segments,
        private readonly CatalogLookup $catalog,
        private readonly VoucherPromotions $promotions,
        private readonly OrderReader $orders,
        private readonly Customers $customers,
        private readonly PhoneNumberPolicy $phones,
        private readonly ConditionChecker $conditions,
        private readonly SubjectReaders $readers,
    ) {}

    /**
     * Cảnh báo cho mọi luật (một lần đọc nhóm/khuyến mãi).
     *
     * @param  iterable<WorkflowRule>  $rules
     * @return array<int, list<string>> rule id => khoá cảnh báo đã dịch
     */
    public function warnings(iterable $rules): array
    {
        $groupIds = array_column($this->segments->groups(), 'id');
        $now = now()->getTimestamp();
        $groupRules = [];
        $warnings = [];
        foreach ($rules as $rule) {
            $list = [];
            foreach ($rule->conditions as $condition) {
                $value = $condition['value'] ?? null;
                $missing = match ($condition['type']) {
                    'customer_in_group', 'customer_not_in_group' => ! in_array((int) $value, $groupIds, true),
                    'order_has_category' => count($this->catalog->adminCategories(array_map('intval', (array) $value), StoreLocale::default())) < count((array) $value),
                    'order_has_brand' => count($this->catalog->visible('brand', array_map('intval', (array) $value), StoreLocale::default())) < count((array) $value),
                    default => false,
                };
                if ($missing) {
                    $list[] = __('vani-workflow::texts.warnings.condition_missing', ['condition' => __("vani-workflow::texts.conditions.{$condition['type']}")]);
                }
            }
            foreach ($rule->actions as $action) {
                $config = $action['config'];
                if ($action['type'] === Steps::ISSUE_VOUCHER && ! ($config['promotion_id'] !== null && ($this->promotions->find((int) $config['promotion_id'], $now)->usable ?? false))) {
                    $list[] = __('vani-workflow::texts.warnings.promotion_missing');
                }
                if ($action['type'] === Steps::ASSIGN_GROUP) {
                    if (! in_array((int) ($config['group_id'] ?? 0), $groupIds, true)) {
                        $list[] = __('vani-workflow::texts.warnings.group_missing');
                    } elseif ($rule->active) {
                        $groupRules[] = $rule->id;
                    }
                }
            }
            $warnings[$rule->id] = $list;
        }
        // Hai luật đang bật cùng chuyển nhóm: luật chạy sau ghi đè (mỗi khách tối đa một nhóm).
        if (count(array_unique($groupRules)) > 1) {
            foreach (array_unique($groupRules) as $id) {
                $warnings[$id][] = __('vani-workflow::texts.warnings.group_conflict');
            }
        }

        return $warnings;
    }

    /**
     * Thử luật trên đơn (số đơn) hoặc khách (SĐT). Không tạo lượt, không gửi tin, không ghi tag. `$event`: giá trị event
     * mà đơn có thật không mang — trạng thái mới của vận đơn (`shipment_to`), lý do huỷ (`reason`).
     *
     * @param  array{shipment_to?: string|null, reason?: string|null}  $event
     * @param  array{trigger: string, conditions: list<array{type: string, value: mixed}>, actions: list<array{id: string, type: string, config: array<string, mixed>}>}  $rule
     * @return array{found: bool, subject: array{order_number: string|null, customer_id: int|null}, conditions: list<array{type: string, passed: bool, actual: string|null}>, passed: bool, steps: list<array{type: string, will_run: bool, note: string|null}>}
     */
    public function dryRun(array $rule, string $lookup, array $event = []): array
    {
        $subject = $this->subjectFor($rule['trigger'], trim($lookup), array_filter(
            ['shipment_to' => trim((string) ($event['shipment_to'] ?? '')), 'reason' => trim((string) ($event['reason'] ?? ''))],
            fn (string $value): bool => $value !== ''));
        if ($subject === null) {
            return ['found' => false, 'subject' => ['order_number' => null, 'customer_id' => null], 'conditions' => [], 'passed' => false, 'steps' => []];
        }
        $reader = $this->readers->for($subject);
        $results = $this->conditions->check($rule['trigger'], $rule['conditions'], $reader);
        $passed = ConditionChecker::passed($results);
        $steps = [];
        foreach ($rule['actions'] as $action) {
            $missing = StepExecutor::missingSubject($action['type'], $subject);
            $steps[] = ['type' => $action['type'], 'will_run' => $passed && $missing === null, 'note' => $missing];
        }

        return [
            'found' => true,
            'subject' => ['order_number' => $reader->order()?->number, 'customer_id' => $subject->customerId],
            'conditions' => $results,
            'passed' => $passed,
            'steps' => $steps,
        ];
    }

    /**
     * @param  array<string, string>  $data
     */
    private function subjectFor(string $trigger, string $lookup, array $data): ?RunSubject
    {
        if ($lookup === '') {
            return null;
        }
        if (Triggers::provides($trigger, Triggers::ORDER)) {
            $order = $this->orders->findByNumber($lookup);

            return $order === null ? null : new RunSubject($order->id, $order->customerId, data: $data);
        }
        $phone = $this->phones->normalize($lookup);
        $customerId = $phone === null ? null : $this->customers->idByPhone($phone);

        return $customerId === null ? null : new RunSubject(customerId: $customerId);
    }
}
