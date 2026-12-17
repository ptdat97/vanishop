<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use DateTimeInterface;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Pricing\Contracts\PriceListSchedule;
use Modules\Pricing\Domain\PriceListType;
use Modules\Pricing\Events\PriceChanged;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Shared\Domain\Schedule\WeeklySchedule;
use Modules\Shared\Support\StoreClock;

final class PriceListScheduler implements PriceListSchedule
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function schedulable(): array
    {
        return PriceList::query()->where('type', '!=', PriceListType::Base->value)->whereNull('managed_by')->orderByDesc('priority')->orderBy('code')->get()
            ->map(fn (PriceList $list): array => ['id' => $list->id, 'code' => $list->code, 'name' => $list->name, 'type' => $list->type->value, 'status' => $list->status])->all();
    }

    public function describe(array $ids): array
    {
        return PriceList::query()->whereKey($ids)->get(['id', 'code', 'managed_by'])
            ->mapWithKeys(fn (PriceList $list): array => [$list->id => ['id' => $list->id, 'code' => $list->code, 'managed_by' => $list->managed_by]])->all();
    }

    public function schedule(int $priceListId, ?DateTimeInterface $startsAt, ?DateTimeInterface $endsAt, bool $active, string $reason, ?WeeklySchedule $recurrence = null): void
    {
        DB::transaction(function () use ($priceListId, $startsAt, $endsAt, $active, $reason, $recurrence): void {
            $list = PriceList::query()->whereKey($priceListId)->lockForUpdate()->first();
            if ($list === null || $list->type === PriceListType::Base) {
                throw new InvalidArgumentException("Bảng giá #{$priceListId} không tồn tại hoặc là bảng giá base.");
            }

            $list->update([
                'starts_at' => $startsAt, 'ends_at' => $endsAt, 'recurrence' => $recurrence?->toArray(), 'status' => $active ? 'active' : 'inactive',
                'lock_version' => $list->lock_version + 1,
            ]);
            $this->audit->record('pricing.price_list.scheduled', 'price_list', $list->id, ['reason' => $reason, 'active' => $active, 'starts_at' => $startsAt?->format(DATE_ATOM), 'ends_at' => $endsAt?->format(DATE_ATOM)]);
            event(new PriceChanged($list->id, $list->prices()->pluck('variant_id')->all()));
        });
    }

    /**
     * Bảng giá đang bật có mốc bắt đầu/kết thúc (kể cả mở/đóng của lịch tuần) trong khoảng (`$since`, `$until`] — giá hiệu
     * lực của các biến thể trong bảng đó đã đổi (không có PriceChanged). Không thuộc contract: lệnh tính lại giá bán dùng.
     *
     * @return list<int>
     */
    public function listsChangedBetween(int $since, int $until): array
    {
        if ($until <= $since) {
            return [];
        }
        [$from, $to] = [Carbon::createFromTimestamp($since), Carbon::createFromTimestamp($until)];
        $ids = PriceList::query()->where('status', 'active')
            ->where(fn (Builder $query) => $query->where(fn (Builder $starts) => $starts->where('starts_at', '>', $from)->where('starts_at', '<=', $to))
                ->orWhere(fn (Builder $ends) => $ends->where('ends_at', '>', $from)->where('ends_at', '<=', $to)))
            ->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        $recurring = PriceList::query()->where('status', 'active')->whereNotNull('recurrence')
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $from))->get(['id', 'recurrence']);
        foreach ($recurring as $list) {
            $boundary = $list->schedule()?->nextBoundaryAfter($since, StoreClock::zone());
            if ($boundary !== null && $boundary <= $until) {
                $ids[] = $list->id;
            }
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    public function nextChangeAfter(int $now): ?int
    {
        $at = Carbon::createFromTimestamp($now);
        $active = fn () => PriceList::query()->where('status', 'active');
        $next = array_map(fn (mixed $value): int => Carbon::parse($value)->getTimestamp(),
            array_filter([$active()->where('starts_at', '>', $at)->min('starts_at'), $active()->where('ends_at', '>', $at)->min('ends_at')]));

        // Lịch lặp (0.5.116): mốc mở/đóng kế tiếp của bảng giá đang bật, chưa hết hạn.
        $recurring = $active()->whereNotNull('recurrence')->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $at))->get(['id', 'recurrence']);
        foreach ($recurring as $list) {
            $boundary = $list->schedule()?->nextBoundaryAfter($now, StoreClock::zone());
            if ($boundary !== null) {
                $next[] = $boundary;
            }
        }

        return $next === [] ? null : min($next);
    }
}
