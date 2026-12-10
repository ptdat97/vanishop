<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Illuminate\Support\Str;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Plugin\Workflow\Domain\Steps;
use Plugin\Workflow\Domain\Triggers;
use Plugin\Workflow\Persistence\WorkflowRule;

/**
 * 5 luật mẫu của spec §1 (D4) — tạo ở trạng thái tắt; nhân viên chọn khuyến mãi/nhóm rồi bật.
 */
final class RuleTemplates
{
    /**
     * @return array<string, array{trigger: string, conditions: list<array{type: string, value: mixed}>, actions: list<array{id: string, type: string, config: array<string, mixed>}>, run_limit: string}>
     */
    public static function all(): array
    {
        $step = fn (string $type, array $config = []): array => ['id' => (string) Str::ulid(), 'type' => $type, 'config' => $config];

        return [
            'welcome_voucher' => [
                'trigger' => Triggers::CUSTOMER_REGISTERED, 'conditions' => [], 'run_limit' => WorkflowRule::PER_CUSTOMER,
                'actions' => [
                    $step(Steps::ISSUE_VOUCHER, ['promotion_id' => null, 'prefix' => 'WELCOME', 'valid_days' => 30]),
                    $step(Steps::NOTIFY, ['category' => NotificationRequest::MARKETING]),
                ],
            ],
            'first_order_thanks' => [
                'trigger' => Triggers::ORDER_DELIVERED, 'conditions' => [['type' => 'first_order', 'value' => null]], 'run_limit' => WorkflowRule::PER_SUBJECT,
                'actions' => [
                    $step(Steps::TAG, ['tag' => __('vani-workflow::texts.templates.first_order_thanks.tag')]),
                    $step(Steps::WAIT, ['hours' => 7 * 24]),
                    $step(Steps::ISSUE_VOUCHER, ['promotion_id' => null, 'prefix' => 'BACK', 'valid_days' => 30]),
                    $step(Steps::NOTIFY, ['category' => NotificationRequest::MARKETING]),
                ],
            ],
            'returned_shipment' => [
                'trigger' => Triggers::SHIPMENT_STATUS_CHANGED, 'conditions' => [['type' => 'shipment_status_in', 'value' => ['returned']]], 'run_limit' => WorkflowRule::PER_SUBJECT,
                'actions' => [
                    $step(Steps::TAG, ['tag' => 'bom-hang']),
                    $step(Steps::CUSTOMER_NOTE, ['note' => __('vani-workflow::texts.templates.returned_shipment.note')]),
                ],
            ],
            'vip_group' => [
                'trigger' => Triggers::ORDER_COMPLETED, 'conditions' => [['type' => 'customer_total_spent_gte', 'value' => 5_000_000]], 'run_limit' => WorkflowRule::PER_CUSTOMER,
                'actions' => [$step(Steps::ASSIGN_GROUP, ['group_id' => null])],
            ],
            'high_value_cod' => [
                'trigger' => Triggers::ORDER_CONFIRMED,
                'conditions' => [['type' => 'payment_method_in', 'value' => ['cod']], ['type' => 'order_total_gte', 'value' => 2_000_000]],
                'run_limit' => WorkflowRule::PER_SUBJECT,
                'actions' => [$step(Steps::ORDER_NOTE, ['note' => __('vani-workflow::texts.templates.high_value_cod.note')])],
            ],
        ];
    }
}
