<?php

declare(strict_types=1);

namespace Plugin\Bundles\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Modules\Shared\Http\ListSort;
use Plugin\Bundles\Persistence\Bundle;

/** Truy vấn đọc cho màn hình Admin của combo — controller không tự truy vấn (D4, R9). */
final class AdminQueries
{
    /**
     * @return LengthAwarePaginator<int, Bundle>
     */
    public function bundles(string $search, string $state, ?ListSort $sort, int $perPage): LengthAwarePaginator
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $query = Bundle::query()->withCount('items')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('slug', 'like', $like)->orWhere('search_name', 'like', $like)))
            ->when($state !== '', fn (Builder $query) => $this->whereState($query, $state, now()));

        return ($sort === null ? $query->orderBy('position')->orderByDesc('id') : $sort->apply($query))->paginate($perPage)->withQueryString();
    }

    /**
     * Cùng điều kiện với `Bundle::isRunningAt()`.
     *
     * @param  Builder<Bundle>  $query
     */
    private function whereState(Builder $query, string $state, Carbon $now): void
    {
        $running = fn (Builder $inner) => $inner->where('active', true)
            ->where(fn (Builder $starts) => $starts->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $ends) => $ends->whereNull('ends_at')->orWhere('ends_at', '>', $now));
        match ($state) {
            'off' => $query->where('active', false),
            'outside_period' => $query->where('active', true)->whereNot($running),
            default => $query->where($running),
        };
    }
}
