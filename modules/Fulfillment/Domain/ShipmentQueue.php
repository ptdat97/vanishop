<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Domain;

/**
 * Tab hàng đợi của danh sách vận đơn Admin (L116): gom trạng thái chuẩn hoá theo việc nhân viên phải làm — chờ đặt hãng,
 * chờ bàn giao, đang giao, giao không thành, đang hoàn — rồi các trạng thái đã kết thúc.
 */
final class ShipmentQueue
{
    /** @var array<string, list<ShipmentStatus>> */
    public const array QUEUES = [
        'to_book' => [ShipmentStatus::PendingBooking, ShipmentStatus::BookingFailed],
        'to_hand_over' => [ShipmentStatus::Created],
        'in_transit' => [ShipmentStatus::PickedUp, ShipmentStatus::InTransit, ShipmentStatus::OutForDelivery],
        'failed_attempt' => [ShipmentStatus::FailedAttempt],
        'returning' => [ShipmentStatus::Returning],
        'delivered' => [ShipmentStatus::Delivered],
        'returned' => [ShipmentStatus::Returned],
        'cancelled' => [ShipmentStatus::Cancelled],
    ];

    /** Hàng đợi cần nhân viên xử lý: số đếm được tô nổi trên tab. */
    public const array NEEDS_ACTION = ['to_book', 'to_hand_over', 'failed_attempt'];

    /**
     * Trạng thái của một hàng đợi; mã lạ → rỗng.
     *
     * @return list<string>
     */
    public static function statuses(string $queue): array
    {
        return array_map(fn (ShipmentStatus $status): string => $status->value, self::QUEUES[$queue] ?? []);
    }

    /**
     * Số vận đơn theo hàng đợi từ số đếm theo trạng thái.
     *
     * @param  array<string, int>  $byStatus
     * @return array<string, int>
     */
    public static function counts(array $byStatus): array
    {
        return array_map(
            fn (array $statuses): int => array_sum(array_map(fn (ShipmentStatus $status): int => $byStatus[$status->value] ?? 0, $statuses)),
            self::QUEUES,
        );
    }
}
