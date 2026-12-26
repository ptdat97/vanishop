<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Domain;

/**
 * Tổng hợp orders.fulfillment_status từ các shipment của đơn.
 */
final class FulfillmentProgress
{
    /**
     * @param  list<ShipmentStatus>  $statuses
     * @param  bool  $covered  các vận đơn chưa huỷ có đủ hàng của đơn; thiếu (một kiện đã huỷ) → đơn không thể "đã gửi", "đã giao"
     */
    public static function orderStatus(array $statuses, bool $covered = true): string
    {
        $active = array_values(array_filter($statuses, fn (ShipmentStatus $status): bool => $status !== ShipmentStatus::Cancelled));
        if ($active === []) {
            return 'unfulfilled';
        }

        $all = fn (ShipmentStatus ...$wanted): bool => array_filter($active, fn (ShipmentStatus $status): bool => ! in_array($status, $wanted, true)) === [];
        $left = count(array_filter($active, fn (ShipmentStatus $status): bool => $status->hasLeftWarehouse()));

        return match (true) {
            $all(ShipmentStatus::Returned) => 'returned_to_sender',
            $covered && $all(ShipmentStatus::Delivered) => 'delivered',
            $covered && $left === count($active) => 'shipped',
            $left > 0 => 'partially_shipped',
            default => 'allocated',
        };
    }

    /**
     * Sự cố giao hàng đang mở của đơn (orders.delivery_issue), null khi không có. Ưu tiên việc nhân viên phải làm sớm
     * nhất: giao không thành công (gọi khách) → đặt vận đơn lỗi (đặt lại) → đang hoàn về (chờ nhận hàng).
     *
     * @param  list<ShipmentStatus>  $statuses
     */
    public static function deliveryIssue(array $statuses): ?string
    {
        foreach ([ShipmentStatus::FailedAttempt, ShipmentStatus::BookingFailed, ShipmentStatus::Returning] as $issue) {
            if (in_array($issue, $statuses, true)) {
                return $issue->value;
            }
        }

        return null;
    }

    /**
     * Hàng của đơn chưa nằm trong vận đơn nào còn hiệu lực (chưa tạo, hoặc kiện đã huỷ).
     *
     * @param  array<int, int>  $ordered  dòng đơn => số lượng hiện tại
     * @param  array<int, int>  $shipped  dòng đơn => tổng số trong các vận đơn chưa huỷ
     * @return array<int, int> dòng đơn => số lượng còn thiếu
     */
    public static function missing(array $ordered, array $shipped): array
    {
        $missing = [];
        foreach ($ordered as $lineId => $quantity) {
            if ($quantity > ($shipped[$lineId] ?? 0)) {
                $missing[$lineId] = $quantity - ($shipped[$lineId] ?? 0);
            }
        }

        return $missing;
    }
}
