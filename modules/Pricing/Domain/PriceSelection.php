<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain;

use Modules\Pricing\Contracts\Data\PriceDecision;

/**
 * Quy tắc chọn giá mặc định (price_list_priority), thuần PHP:
 * 1. Giá thấp nhất trong các bảng giá khách được hưởng thắng (0.5.189 — khách thành viên không bao giờ trả cao hơn khách
 *    vãng lai); cùng giá → priority cao hơn; vẫn trùng → id nhỏ hơn (ổn định). Bảng giá không dùng để nâng giá: giá cao
 *    hơn giá niêm yết không bao giờ thắng.
 * 2. Giá gốc (compare_at): lấy compare_at của mức thắng nếu lớn hơn giá bán; nếu mức thắng không phải
 *    bảng base thì dùng giá base cao nhất khi lớn hơn giá bán. Không có thì null (không hiển thị giảm giá).
 * 3. Decision trace (0.5.198): lý do thắng ({@see PriceDecision}::REASON_*) và kết quả của từng mức đã xét (OUTCOME_*).
 *
 * @see docs/03-domains/catalog-pricing.md §6
 */
final class PriceSelection
{
    /**
     * @param  list<PriceCandidate>  $candidates
     */
    public static function choose(array $candidates): ?SelectedPrice
    {
        if ($candidates === []) {
            return null;
        }

        usort($candidates, fn (PriceCandidate $a, PriceCandidate $b): int => [$a->amount->amount, $b->priority, $a->priceListId]
            <=> [$b->amount->amount, $a->priority, $b->priceListId]);
        $winner = $candidates[0];

        $compareAt = null;
        if ($winner->compareAt !== null && $winner->compareAt->greaterThan($winner->amount)) {
            $compareAt = $winner->compareAt;
        } elseif ($winner->type !== PriceListType::Base) {
            foreach ($candidates as $candidate) {
                if ($candidate->type === PriceListType::Base && $candidate->amount->greaterThan($winner->amount)
                    && ($compareAt === null || $candidate->amount->greaterThan($compareAt))) {
                    $compareAt = $candidate->amount;
                }
            }
        }

        return new SelectedPrice($winner->amount, $compareAt, $winner->priceListId, $winner->priceListCode,
            self::reason($candidates), array_map(fn (PriceCandidate $candidate): array => [
                'price_list_code' => $candidate->priceListCode, 'type' => $candidate->type->value, 'priority' => $candidate->priority,
                'amount' => $candidate->amount->amount, 'compare_at' => $candidate->compareAt?->amount, 'outcome' => self::outcome($candidate, $winner),
            ], $candidates));
    }

    /**
     * @param  non-empty-list<PriceCandidate>  $ranked
     */
    private static function reason(array $ranked): string
    {
        $runnerUp = $ranked[1] ?? null;

        return match (true) {
            $runnerUp === null => PriceDecision::REASON_ONLY_PRICE,
            $runnerUp->amount->amount > $ranked[0]->amount->amount => PriceDecision::REASON_LOWEST_PRICE,
            $runnerUp->priority < $ranked[0]->priority => PriceDecision::REASON_PRIORITY_TIEBREAK,
            default => PriceDecision::REASON_ORDER_TIEBREAK,
        };
    }

    private static function outcome(PriceCandidate $candidate, PriceCandidate $winner): string
    {
        return match (true) {
            $candidate === $winner => PriceDecision::OUTCOME_SELECTED,
            $candidate->amount->amount > $winner->amount->amount => PriceDecision::OUTCOME_HIGHER_PRICE,
            $candidate->priority < $winner->priority => PriceDecision::OUTCOME_LOWER_PRIORITY,
            default => PriceDecision::OUTCOME_LATER_LIST,
        };
    }
}
