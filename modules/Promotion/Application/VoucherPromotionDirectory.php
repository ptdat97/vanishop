<?php

declare(strict_types=1);

namespace Modules\Promotion\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Promotion\Contracts\Data\VoucherPromotion;
use Modules\Promotion\Contracts\VoucherPromotions;
use Modules\Promotion\Persistence\Models\Promotion;

final class VoucherPromotionDirectory implements VoucherPromotions
{
    public function available(int $now): array
    {
        return Promotion::query()
            ->where('requires_voucher', true)
            ->where('status', 'active')
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', Carbon::createFromTimestamp($now)))
            ->orderByDesc('id')
            ->get()
            ->map(fn (Promotion $promotion): VoucherPromotion => $this->present($promotion, $now))
            ->values()->all();
    }

    public function find(int $promotionId, int $now): ?VoucherPromotion
    {
        $promotion = Promotion::query()->whereKey($promotionId)->where('requires_voucher', true)->first();

        return $promotion === null ? null : $this->present($promotion, $now);
    }

    private function present(Promotion $promotion, int $now): VoucherPromotion
    {
        return new VoucherPromotion(
            id: $promotion->id,
            name: $promotion->name,
            status: $promotion->status,
            startsAt: $promotion->starts_at?->getTimestamp(),
            endsAt: $promotion->ends_at?->getTimestamp(),
            running: $promotion->isRunningAt($now),
            usable: $promotion->status === 'active' && ($promotion->ends_at === null || $promotion->ends_at->getTimestamp() > $now),
            managedBy: $promotion->managed_by,
        );
    }
}
