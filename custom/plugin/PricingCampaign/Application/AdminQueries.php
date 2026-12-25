<?php

declare(strict_types=1);

namespace Plugin\PricingCampaign\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Modules\Shared\Http\ListSort;
use Plugin\PricingCampaign\Persistence\PricingCampaign;

/** Truy vấn đọc cho màn hình Admin của chiến dịch giá — controller không tự truy vấn (D4, R9). */
final class AdminQueries
{
    /**
     * @return LengthAwarePaginator<int, PricingCampaign>
     */
    public function campaigns(string $search, string $state, ?ListSort $sort, int $perPage): LengthAwarePaginator
    {
        $query = PricingCampaign::query()->withCount('items')
            ->when($search !== '', fn (EloquentBuilder $query) => $query->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->when($state !== '', fn (EloquentBuilder $query) => $this->whereState($query, $state, now()));

        return ($sort === null ? $query->orderByDesc('id') : $sort->apply($query))->paginate($perPage)->withQueryString();
    }

    /**
     * Tên chiến dịch khác đang bật, trùng thời gian và có chung sản phẩm.
     *
     * @return list<string>
     */
    public function overlapping(PricingCampaign $campaign): array
    {
        return array_values(PricingCampaign::query()->whereKeyNot($campaign->id)->where('status', 'active')
            ->where('starts_at', '<', $campaign->ends_at)->where('ends_at', '>', $campaign->starts_at)
            ->whereHas('items', fn (Builder $query) => $query->whereIn('product_id', $campaign->items->pluck('product_id')))->pluck('name')->all());
    }

    /**
     * Cùng điều kiện với `PricingCampaign::state()` (trừ khung giờ của lịch lặp).
     *
     * @param  EloquentBuilder<PricingCampaign>  $query
     */
    private function whereState(EloquentBuilder $query, string $state, Carbon $now): void
    {
        $live = fn () => $query->whereNotIn('status', ['draft', 'stopped']);
        match ($state) {
            'draft', 'stopped' => $query->where('status', $state),
            'ended' => $live()->where('ends_at', '<=', $now),
            'scheduled' => $live()->where('starts_at', '>', $now)->where('ends_at', '>', $now),
            default => $live()->where('starts_at', '<=', $now)->where('ends_at', '>', $now),
        };
    }
}
