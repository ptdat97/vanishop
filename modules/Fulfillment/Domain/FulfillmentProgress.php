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
     * @param  bool  $covered  các vận đơn chưa huỷ, chưa hoàn về có đủ hàng của đơn; thiếu (một kiện đã huỷ hoặc hoàn về) → đơn
     *                         không thể "đã gửi", "đã giao"
     */
    public static function orderStatus(array $statuses, bool $covered = true): string
    {
        $active = array_values(array_filter($statuses, fn (ShipmentStatus $status): bool => $status !== ShipmentStatus::Cancelled));
        if ($active === []) {
            return 'unfulfilled';
        }

        // Kiện đã hoàn về không chặn "đã giao": đủ hàng hay chưa do `$covered` quyết định.
        $forward = array_filter($active, fn (ShipmentStatus $status): bool => $status !== ShipmentStatus::Returned);
        $delivered = array_filter($forward, fn (ShipmentStatus $status): bool => $status === ShipmentStatus::Delivered);
        $left = count(array_filter($active, fn (ShipmentStatus $status): bool => $status->hasLeftWarehouse()));

        return match (true) {
            $forward === [] => 'returned_to_sender',
            $covered && $delivered === $forward => 'delivered',
            $covered && $left === count($active) => 'shipped',
            $left > 0 => 'partially_shipped',
            default => 'allocated',
        };
    }

    /**
     * Sự cố giao hàng đang mở của đơn (orders.delivery_issue), null khi không có. Ưu tiên việc nhân viên phải làm sớm
     * nhất: giao không thành công (gọi khách) → đặt vận đơn lỗi (đặt lại) → đang hoàn về (chờ nhận hàng) → đã hoàn về trong
     * khi kiện khác đã giao (chốt đơn theo phần đã giao).
     *
     * @param  list<ShipmentStatus>  $statuses
     * @param  bool  $unsettledReturn  đơn còn phần hoàn về chờ chốt
     */
    public static function deliveryIssue(array $statuses, bool $unsettledReturn = false): ?string
    {
        foreach ([ShipmentStatus::FailedAttempt, ShipmentStatus::BookingFailed, ShipmentStatus::Returning] as $issue) {
            if (in_array($issue, $statuses, true)) {
                return $issue->value;
            }
        }

        return $unsettledReturn ? ShipmentStatus::Returned->value : null;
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
