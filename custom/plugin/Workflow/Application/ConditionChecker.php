<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Illuminate\Support\Str;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Plugin\Workflow\Domain\Conditions;
use Plugin\Workflow\Domain\Triggers;

/**
 * Xét điều kiện của luật trên dữ liệu đọc lại lúc chạy (spec §4). Trả từng dòng Đúng/Sai để lượt chạy và "Thử luật"
 * giải thích được. Điều kiện thiếu đối tượng hoặc trỏ tới dữ liệu đã xoá → Sai.
 */
final class ConditionChecker
{
    public const string STANDING = 'order_standing';

    /**
     * @param  list<array{type: string, value?: mixed}>  $conditions
     * @return list<array{type: string, passed: bool, actual: string|null}>
     */
    public function check(string $trigger, array $conditions, SubjectReader $reader): array
    {
        $results = [];
        if (Triggers::requiresStandingOrder($trigger)) {
            $order = $reader->order();
            $results[] = [
                'type' => self::STANDING,
                'passed' => $order !== null && $order->status !== OrderStatus::Cancelled && $order->returnStatus !== 'returned',
                'actual' => $order === null ? null : ($order->status === OrderStatus::Cancelled ? 'cancelled' : $order->returnStatus),
            ];
        }
        foreach ($conditions as $condition) {
            $results[] = ['type' => $condition['type'], ...$this->one($trigger, $condition['type'], $condition['value'] ?? null, $reader)];
        }

        return $results;
    }

    /**
     * @param  list<array{type: string, passed: bool, actual: string|null}>  $results
     */
    public static function passed(array $results): bool
    {
        return array_filter($results, fn (array $result): bool => ! $result['passed']) === [];
    }

    /**
     * @return array{passed: bool, actual: string|null}
     */
    private function one(string $trigger, string $type, mixed $value, SubjectReader $reader): array
    {
        if (! Conditions::allowed($type, $trigger)) {
            return ['passed' => false, 'actual' => null];
        }
        $order = $reader->order();
        // Ngưỡng tiền nhập bằng tiền tệ của cửa hàng: đơn dùng tiền tệ khác không so được → Sai (ADR-061).
        $orderTotal = $order?->currencyCode === config('vanishop.currency') ? $order->totalAmount : null;
        $stats = $reader->customerStats();
        $segment = $reader->segment();
        $list = array_map('strval', is_array($value) ? $value : []);
        $ids = array_map('intval', $list);

        return match ($type) {
            'order_total_gte' => $this->compare($orderTotal, fn (int $actual): bool => $actual >= (int) $value),
            'order_total_lte' => $this->compare($orderTotal, fn (int $actual): bool => $actual <= (int) $value),
            'payment_method_in' => ['passed' => $order !== null && in_array($order->paymentMethod, $list, true), 'actual' => $order?->paymentMethod],
            'order_source_in' => ['passed' => $order !== null && in_array($order->source, $list, true), 'actual' => $order?->source],
            'order_has_category' => $this->intersects($order === null ? [] : $reader->categoryIds(), $ids),
            'order_has_brand' => $this->intersects($order === null ? [] : $reader->brandIds(), $ids),
            'first_order' => ['passed' => $order !== null && $order->parentOrderId === null && $stats !== null && $stats['orders_count'] <= 1, 'actual' => $stats === null ? null : (string) $stats['orders_count']],
            'cancel_reason_in' => $this->mentions((string) ($reader->subject->data['reason'] ?? ''), $list),
            'shipment_status_in' => $this->inList((string) ($reader->subject->data['shipment_to'] ?? ''), $list),
            'customer_in_group' => ['passed' => $segment !== null && $segment->groupId === (int) $value, 'actual' => $segment?->groupName],
            'customer_not_in_group' => ['passed' => $segment !== null && $segment->groupId !== (int) $value, 'actual' => $segment?->groupName],
            'customer_has_tag' => ['passed' => $segment !== null && in_array(self::tag((string) $value), $segment->tags, true), 'actual' => $segment === null ? null : implode(', ', $segment->tags)],
            'customer_not_has_tag' => ['passed' => $segment !== null && ! in_array(self::tag((string) $value), $segment->tags, true), 'actual' => $segment === null ? null : implode(', ', $segment->tags)],
            'customer_total_spent_gte' => $this->compare($stats['total_spent'] ?? null, fn (int $actual): bool => $actual >= (int) $value),
            'customer_orders_count_gte' => $this->compare($stats['orders_count'] ?? null, fn (int $actual): bool => $actual >= (int) $value),
            default => ['passed' => false, 'actual' => null],
        };
    }

    /** Tag lưu ở Core dạng slug (`CustomerSegments::tag`). */
    public static function tag(string $name): string
    {
        return Str::limit(Str::slug($name), 40, '');
    }

    /**
     * @param  callable(int): bool  $test
     * @return array{passed: bool, actual: string|null}
     */
    private function compare(?int $actual, callable $test): array
    {
        return ['passed' => $actual !== null && $test($actual), 'actual' => $actual === null ? null : (string) $actual];
    }

    /**
     * @param  list<int>  $actual
     * @param  list<int>  $wanted
     * @return array{passed: bool, actual: string|null}
     */
    private function intersects(array $actual, array $wanted): array
    {
        return ['passed' => array_intersect($actual, $wanted) !== [], 'actual' => implode(',', $actual)];
    }

    /**
     * Lý do huỷ là mã hệ thống (`payment_timeout`…) hoặc chữ nhân viên/khách nhập: khớp khi chứa một trong các cụm (không
     * phân biệt hoa thường).
     *
     * @param  list<string>  $list
     * @return array{passed: bool, actual: string|null}
     */
    private function mentions(string $actual, array $list): array
    {
        $passed = $actual !== '' && array_filter($list, fn (string $needle): bool => trim($needle) !== '' && mb_stripos($actual, trim($needle)) !== false) !== [];

        return ['passed' => $passed, 'actual' => $actual === '' ? null : $actual];
    }

    /**
     * @param  list<string>  $list
     * @return array{passed: bool, actual: string|null}
     */
    private function inList(string $actual, array $list): array
    {
        return ['passed' => $actual !== '' && in_array($actual, $list, true), 'actual' => $actual === '' ? null : $actual];
    }
}
