<?php

declare(strict_types=1);

namespace Modules\Returns\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\DeferredPage;

/**
 * Truy vấn đọc cho màn hình Admin của Returns — controller không tự truy vấn (D4, R9).
 */
final class AdminQueries
{
    /**
     * Danh sách yêu cầu đổi trả: lọc trạng thái, tìm theo số yêu cầu hoặc số đơn, id do bộ lọc plugin trả.
     *
     * @param  list<int>|null  $ids
     * @return LengthAwarePaginator<int, ReturnRequest>
     */
    public function returns(string $status, string $search, ?int $orderId, ?array $ids, int $perPage, ?ListSort $sort = null): LengthAwarePaginator
    {
        return DeferredPage::paginate(ReturnRequest::query()->withCount('lines')->when($status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match->where('number', $search)->orWhere('order_id', $orderId ?? 0)))
            ->when($ids !== null, fn (Builder $query) => $query->whereIn('id', $ids))
            ->when($sort !== null, fn (Builder $query) => $sort->apply($query), fn (Builder $query) => $query->orderByDesc('id')), $perPage); // trang sâu nhanh (L54)
    }

    /**
     * @return array<string, int> trạng thái => số yêu cầu (thẻ lọc)
     */
    public function countsByStatus(): array
    {
        return ReturnRequest::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn (mixed $total): int => (int) $total)->all();
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, ReturnRequest>
     */
    public function returnsByIds(array $ids, bool $withLines = false): Collection
    {
        return ReturnRequest::query()->when($withLines, fn (Builder $query) => $query->with('lines'))->whereIn('id', $ids)->get();
    }
}
