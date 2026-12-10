<?php

declare(strict_types=1);

namespace Plugin\Workflow\Domain;

/**
 * Điều kiện "Nếu" có kiểu (spec §4): mỗi điều kiện cần một đối tượng và một kiểu ô nhập. Các điều kiện nối bằng AND (D1).
 */
final class Conditions
{
    /**
     * @var array<string, array{subject: string, input: string, triggers?: list<string>}>
     *
     * input: money (số tiền ≥ 0) | number (số nguyên ≥ 1) | flag (không cần giá trị) | list (danh sách mã) |
     * categories | brands (danh sách id) | group (id nhóm) | tag (tên tag)
     */
    public const array ALL = [
        'order_total_gte' => ['subject' => Triggers::ORDER, 'input' => 'money'],
        'order_total_lte' => ['subject' => Triggers::ORDER, 'input' => 'money'],
        'payment_method_in' => ['subject' => Triggers::ORDER, 'input' => 'list'],
        'order_source_in' => ['subject' => Triggers::ORDER, 'input' => 'list'],
        'order_has_category' => ['subject' => Triggers::ORDER, 'input' => 'categories'],
        'order_has_brand' => ['subject' => Triggers::ORDER, 'input' => 'brands'],
        'first_order' => ['subject' => Triggers::ORDER, 'input' => 'flag'],
        'cancel_reason_in' => ['subject' => Triggers::ORDER, 'input' => 'list', 'triggers' => [Triggers::ORDER_CANCELLED]],
        'shipment_status_in' => ['subject' => Triggers::SHIPMENT, 'input' => 'list', 'triggers' => [Triggers::SHIPMENT_STATUS_CHANGED]],
        'customer_in_group' => ['subject' => Triggers::CUSTOMER, 'input' => 'group'],
        'customer_not_in_group' => ['subject' => Triggers::CUSTOMER, 'input' => 'group'],
        'customer_has_tag' => ['subject' => Triggers::CUSTOMER, 'input' => 'tag'],
        'customer_not_has_tag' => ['subject' => Triggers::CUSTOMER, 'input' => 'tag'],
        'customer_total_spent_gte' => ['subject' => Triggers::CUSTOMER, 'input' => 'money'],
        'customer_orders_count_gte' => ['subject' => Triggers::CUSTOMER, 'input' => 'number'],
    ];

    /** Điều kiện dùng được với sự kiện: sự kiện cung cấp đối tượng, và nằm trong danh sách sự kiện riêng nếu có. */
    public static function allowed(string $type, string $trigger): bool
    {
        $definition = self::ALL[$type] ?? null;

        return $definition !== null
            && Triggers::provides($trigger, $definition['subject'])
            && (! isset($definition['triggers']) || in_array($trigger, $definition['triggers'], true));
    }

    /**
     * @return list<string>
     */
    public static function forTrigger(string $trigger): array
    {
        return array_values(array_filter(array_keys(self::ALL), fn (string $type): bool => self::allowed($type, $trigger)));
    }
}
