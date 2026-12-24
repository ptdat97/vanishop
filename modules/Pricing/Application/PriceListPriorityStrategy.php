<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Pricing\Contracts\Data\PriceDecision;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\Data\ResolvedPrice;
use Modules\Pricing\Contracts\PricingStrategy;
use Modules\Pricing\Domain\PriceCandidate;
use Modules\Pricing\Domain\PriceListType;
use Modules\Pricing\Domain\PriceSelection;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Domain\Schedule\WeeklySchedule;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreCurrency;

/**
 * Chiến lược mặc định: bảng giá đang hiệu lực của kênh → PriceSelection (giá thấp nhất, rồi priority; giá gốc).
 * 1 truy vấn cho cả lô variant (dùng được cho trang danh sách). Kèm decision trace (0.5.198): mức đã xét và bảng bị loại.
 */
final class PriceListPriorityStrategy implements PricingStrategy
{
    public const string CODE = 'price_list_priority';

    public function __construct(private readonly PriceQuotaService $quotas) {}

    public function code(): string
    {
        return self::CODE;
    }

    public function resolve(array $variantIds, PricingContext $context): array
    {
        if ($variantIds === []) {
            return [];
        }

        $now = Carbon::createFromTimestamp($context->now);

        $rows = DB::table('prices')
            ->join('price_lists', 'price_lists.id', '=', 'prices.price_list_id')
            ->where(fn (Builder $query) => $query->whereNull('price_lists.customer_group_id')
                ->when($context->customerGroupId !== null, fn (Builder $q) => $q->orWhere('price_lists.customer_group_id', $context->customerGroupId)))
            ->where('price_lists.status', 'active')
            ->where('price_lists.currency_code', $context->currencyCode ?? StoreCurrency::code())
            ->where(fn (Builder $query) => $query->whereNull('price_lists.starts_at')->orWhere('price_lists.starts_at', '<=', $now))
            ->where(fn (Builder $query) => $query->whereNull('price_lists.ends_at')->orWhere('price_lists.ends_at', '>', $now))
            ->whereIn('prices.variant_id', $variantIds)
            ->where('prices.min_qty', 1)
            ->get(['prices.variant_id', 'prices.amount', 'prices.compare_at_amount', 'price_lists.id as list_id', 'price_lists.code', 'price_lists.type', 'price_lists.priority', 'price_lists.currency_code', 'price_lists.recurrence']);

        // Lịch lặp theo tuần (0.5.116): bảng giá ngoài khung giờ không tham gia — sale cuối tuần, khung giờ vàng.
        $inWindow = [];
        /** @var array<int, list<array{price_list_code: string, reason: string}>> $excluded bảng bị loại trước khi xét, theo variant (decision trace) */
        $excluded = [];
        $rows = $rows->filter(function (object $row) use (&$inWindow, &$excluded, $context): bool {
            if ($row->recurrence === null) {
                return true;
            }

            $open = $inWindow[$row->list_id] ??= (WeeklySchedule::fromArray(json_decode((string) $row->recurrence, true))?->isOpenAt($context->now, StoreClock::zone()) ?? true);
            if (! $open) {
                $excluded[(int) $row->variant_id][] = ['price_list_code' => (string) $row->code, 'reason' => PriceDecision::EXCLUDED_OUTSIDE_SCHEDULE];
            }

            return $open;
        });

        // Suất giá (0.5.117): hết suất hoặc khách đã dùng hết lượt → mức giá không tham gia (giá về giá thường).
        $variantsByList = [];
        foreach ($rows as $row) {
            if ((string) $row->type !== PriceListType::Base->value) {
                $variantsByList[(int) $row->list_id][] = (int) $row->variant_id;
            }
        }
        $exhausted = $this->quotas->exhausted($variantsByList, $context->customerId);
        if ($exhausted !== []) {
            $rows = $rows->reject(function (object $row) use ($exhausted, &$excluded): bool {
                if (! isset($exhausted[$row->list_id.':'.$row->variant_id])) {
                    return false;
                }
                $excluded[(int) $row->variant_id][] = ['price_list_code' => (string) $row->code, 'reason' => PriceDecision::EXCLUDED_QUOTA_EXHAUSTED];

                return true;
            });
        }

        $resolved = [];
        foreach ($rows->groupBy('variant_id') as $variantId => $group) {
            $selected = PriceSelection::choose($group->map(fn (object $row): PriceCandidate => new PriceCandidate(
                priceListId: (int) $row->list_id,
                priceListCode: (string) $row->code,
                type: PriceListType::from((string) $row->type),
                priority: (int) $row->priority,
                amount: Money::of((int) $row->amount, (string) $row->currency_code),
                compareAt: $row->compare_at_amount === null ? null : Money::of((int) $row->compare_at_amount, (string) $row->currency_code),
            ))->values()->all());

            if ($selected !== null) {
                $resolved[(int) $variantId] = new ResolvedPrice((int) $variantId, $selected->amount, $selected->compareAt, $selected->discountPercent(), $selected->priceListCode,
                    new PriceDecision($this->code(), $selected->reason, $selected->candidates, $excluded[(int) $variantId] ?? []));
            }
        }

        return $resolved;
    }
}
