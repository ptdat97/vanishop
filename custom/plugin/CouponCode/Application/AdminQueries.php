<?php

declare(strict_types=1);

namespace Plugin\CouponCode\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Modules\Shared\Http\ListSort;
use Plugin\CouponCode\Persistence\Coupon;

/** Truy vấn đọc cho màn hình Admin của mã giảm giá — controller không tự truy vấn (D4, R9). */
final class AdminQueries
{
    /**
     * @param  list<int>  $promotionIds  khuyến mãi có mã đã phát khớp từ khoá
     * @return LengthAwarePaginator<int, Coupon>
     */
    public function coupons(string $search, array $promotionIds, string $state, ?ListSort $sort, int $perPage): LengthAwarePaginator
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $query = Coupon::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('code', 'like', $like)->orWhere('prefix', 'like', $like)->orWhere('name', 'like', $like)
                ->when($promotionIds !== [], fn (Builder $match) => $match->orWhereIn('promotion_id', $promotionIds))))
            ->when($state !== '', fn (Builder $query) => $this->whereState($query, $state, now()));

        return ($sort === null ? $query->orderByDesc('id') : $sort->apply($query))->paginate($perPage)->withQueryString();
    }

    /**
     * Lọc theo trạng thái hiển thị — cùng điều kiện với `state()` (L100).
     *
     * @param  Builder<Coupon>  $query
     */
    private function whereState(Builder $query, string $state, Carbon $now): void
    {
        $started = fn (Builder $inner) => $inner->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
        $notEnded = fn (Builder $inner) => $inner->whereNull('ends_at')->orWhere('ends_at', '>', $now);
        match ($state) {
            'off' => $query->where('active', false),
            'ended' => $query->where('active', true)->where('ends_at', '<=', $now),
            'scheduled' => $query->where('active', true)->where('starts_at', '>', $now)->where($notEnded),
            default => $query->where('active', true)->where($started)->where($notEnded),
        };
    }
}
