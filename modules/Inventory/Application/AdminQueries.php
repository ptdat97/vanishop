<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Persistence\Models\StockCount;
use Modules\Inventory\Persistence\Models\StockReceipt;

/**
 * Truy vấn đọc cho màn hình Admin của Inventory — controller không tự truy vấn (D4, R9).
 */
final class AdminQueries
{
    public function location(int $id): Location
    {
        return Location::query()->findOrFail($id);
    }

    /**
     * Phiếu nhập (A6), mới nhất trước; tìm theo số phiếu / nhà cung cấp.
     *
     * @return LengthAwarePaginator<int, StockReceipt>
     */
    public function receipts(string $search, ?string $status, int $perPage): LengthAwarePaginator
    {
        return StockReceipt::query()->with('location:id,code,name')->withCount('lines')->withSum('lines', 'quantity')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match->where('number', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('supplier', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Kho VaniShop quản lý tồn vật lý (nhập hàng được). Kho đầu tiên là kho chọn sẵn ở phiếu nhập và kiểm kê: cùng độ ưu
     * tiên thì kho giao đơn online đứng trước.
     *
     * @return list<Location>
     */
    public function managedLocations(): array
    {
        return array_values(array_filter(Location::query()->orderByDesc('priority')->orderByDesc('ships_online_orders')->orderBy('code')->get()->all(), fn (Location $location): bool => $location->managesOnHand()));
    }

    /**
     * Phiên kiểm kê (A7), mới nhất trước.
     *
     * @return LengthAwarePaginator<int, StockCount>
     */
    public function counts(?string $status, int $perPage): LengthAwarePaginator
    {
        return StockCount::query()->with('location:id,code,name')->withCount('lines')
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }
}
