<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Fulfillment\Domain\ShipmentQueue;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\DeferredPage;

/**
 * Truy vấn đọc cho màn hình Admin và webhook của Fulfillment — controller không tự truy vấn (D4, R9).
 */
final class AdminQueries
{
    /**
     * Danh sách vận đơn: lọc hàng đợi (tab, `ShipmentQueue`), trạng thái, theo đơn (`$orderId` null = mọi đơn, 0 = không đơn
     * nào), id do bộ lọc plugin trả.
     *
     * @param  list<int>|null  $ids
     * @return LengthAwarePaginator<int, Shipment>
     */
    public function shipments(string $status, ?int $orderId, ?array $ids, int $perPage, ?ListSort $sort = null, string $queue = ''): LengthAwarePaginator
    {
        return DeferredPage::paginate(Shipment::query()->with('lines')
            ->when($queue !== '', fn (Builder $query) => $query->whereIn('status', ShipmentQueue::statuses($queue)))
            ->when($status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($orderId !== null, fn (Builder $query) => $query->where('order_id', $orderId))
            ->when($ids !== null, fn (Builder $query) => $query->whereIn('id', $ids))
            ->when($sort !== null, fn (Builder $query) => $sort->apply($query), fn (Builder $query) => $query->orderByDesc('id')), $perPage); // trang sâu nhanh (L54)
    }

    /**
     * Số vận đơn theo trạng thái cho tab hàng đợi — cùng bộ lọc đơn/plugin của danh sách, không theo tab hay trạng thái đang
     * chọn. Một truy vấn gom nhóm trên chỉ mục `status`.
     *
     * @param  list<int>|null  $ids
     * @return array<string, int>
     */
    public function statusCounts(?int $orderId, ?array $ids): array
    {
        return Shipment::query()
            ->when($orderId !== null, fn (Builder $query) => $query->where('order_id', $orderId))
            ->when($ids !== null, fn (Builder $query) => $query->whereIn('id', $ids))
            ->toBase()->groupBy('status')->selectRaw('status, count(*) as aggregate')
            ->pluck('aggregate', 'status')->map(fn (mixed $count): int => (int) $count)->all();
    }

    public function hasActiveShipments(int $orderId): bool
    {
        return Shipment::query()->where('order_id', $orderId)->where('status', '!=', ShipmentStatus::Cancelled)->exists();
    }

    /**
     * @param  list<int>  $orderIds
     * @return Collection<int, Shipment>
     */
    public function activeShipmentsOf(array $orderIds): Collection
    {
        return Shipment::query()->whereIn('order_id', $orderIds)->where('status', '!=', ShipmentStatus::Cancelled)->get();
    }

    /**
     * @param  list<int>  $orderIds
     * @return Collection<int, Shipment>
     */
    public function shipmentsOf(array $orderIds, ShipmentStatus $status): Collection
    {
        return Shipment::query()->whereIn('order_id', $orderIds)->where('status', $status)->get();
    }

    /**
     * @param  list<int>  $shipmentIds
     * @return Collection<int, Shipment>
     */
    public function readyShipments(array $shipmentIds): Collection
    {
        return Shipment::query()->whereKey($shipmentIds)->where('status', ShipmentStatus::Created)
            ->whereNotNull('tracking_number')->where('tracking_number', '!=', '')->get();
    }

    public function byTracking(string $carrier, string $trackingNumber): ?Shipment
    {
        return Shipment::query()->where('carrier_code', $carrier)->where('tracking_number', $trackingNumber)->first();
    }
}
