<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Shared\Support\StoreClock;
use Plugin\Loyalty\Persistence\LoyaltyAccount;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry;
use Plugin\Loyalty\Persistence\LoyaltyTier;

/** Truy vấn đọc cho màn hình Admin → Tích điểm — controller không tự truy vấn (D4, R9). */
final class AdminQueries
{
    /**
     * Sổ điểm, mới nhất trước. `$from`, `$to`: ngày `Y-m-d` theo giờ cửa hàng, gồm cả ngày cuối.
     *
     * @return LengthAwarePaginator<int, LoyaltyLedgerEntry>
     */
    public function entries(?int $customerId, ?string $type, ?string $from, ?string $to, int $perPage): LengthAwarePaginator
    {
        return LoyaltyLedgerEntry::query()
            ->when($customerId !== null, fn (Builder $query) => $query->where('customer_id', $customerId))
            ->when($type, fn (Builder $query, string $value) => $query->where('type', $value))
            ->when($from, fn (Builder $query, string $day) => $query->where('created_at', '>=', StoreClock::fromInput($day.'T00:00')))
            ->when($to, fn (Builder $query, string $day) => $query->where('created_at', '<', StoreClock::fromInput($day.'T00:00')->addDay()))
            ->orderByDesc('id')->paginate($perPage)->withQueryString();
    }

    /**
     * @return Collection<int, LoyaltyTier>
     */
    public function tiers(): Collection
    {
        return LoyaltyTier::query()->orderBy('threshold_amount')->get();
    }

    /**
     * @return array<int, int> id hạng → số khách
     */
    public function customersByTier(): array
    {
        return LoyaltyAccount::query()->toBase()->whereNotNull('tier_id')->groupBy('tier_id')->selectRaw('tier_id, count(*) as total')->pluck('total', 'tier_id')
            ->map(fn (mixed $total): int => (int) $total)->all();
    }
}
