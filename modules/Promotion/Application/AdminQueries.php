<?php

declare(strict_types=1);

namespace Modules\Promotion\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Promotion\Persistence\Models\Campaign;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Promotion\Persistence\Models\Voucher;
use Modules\Shared\Http\ListSort;

/**
 * Truy vấn đọc cho màn hình Admin của Promotion — controller không tự truy vấn (D4, R9).
 */
final class AdminQueries
{
    /**
     * @param  list<int>|null  $ids  id do bộ lọc plugin trả; null = không lọc
     * @param  string  $search  một phần tên khuyến mãi, hoặc đầu mã giảm giá
     * @return LengthAwarePaginator<int, Promotion>
     */
    public function promotions(?array $ids, ?ListSort $sort, int $perPage, string $search = ''): LengthAwarePaginator
    {
        return Promotion::query()->withCount('vouchers')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhereIn('id', Voucher::query()->select('promotion_id')->where('code', 'like', addcslashes(Voucher::normalize($search), '%_\\').'%'))))
            ->when($ids !== null, fn (Builder $query) => $query->whereIn('id', $ids))
            ->when($sort !== null, fn (Builder $query) => $sort->apply($query), fn (Builder $query) => $query->orderByDesc('priority')->orderByDesc('id'))
            ->paginate($perPage)->withQueryString();
    }

    /**
     * Kèm `promotions_count` và `price_lists_count`.
     *
     * @return Collection<int, Campaign>
     */
    public function campaigns(): Collection
    {
        return Campaign::query()->withCount('promotions')
            ->selectSub(DB::table('campaign_price_lists')->selectRaw('count(*)')->whereColumn('campaign_id', 'campaigns.id'), 'price_lists_count')
            ->orderByDesc('starts_at')->get();
    }

    /**
     * Khuyến mãi chọn được cho chiến dịch: không do plugin quản lý, chưa thuộc chiến dịch nào hoặc thuộc chính chiến dịch đang sửa.
     *
     * @return Collection<int, Promotion>
     */
    public function promotionsForCampaign(?int $campaignId): Collection
    {
        return Promotion::query()->whereNull('managed_by')->where(fn (Builder $query) => $query->whereNull('campaign_id')->when($campaignId !== null, fn (Builder $q) => $q->orWhere('campaign_id', $campaignId)))
            ->orderByDesc('id')->get(['id', 'name', 'requires_voucher']);
    }
}
