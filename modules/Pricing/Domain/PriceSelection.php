<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain;

/**
 * Quy tắc chọn giá mặc định (price_list_priority), thuần PHP:
 * 1. Giá thấp nhất trong các bảng giá khách được hưởng thắng (0.5.189 — khách thành viên không bao giờ trả cao hơn khách
 *    vãng lai); cùng giá → priority cao hơn; vẫn trùng → id nhỏ hơn (ổn định). Bảng giá không dùng để nâng giá: giá cao
 *    hơn giá niêm yết không bao giờ thắng.
 * 2. Giá gốc (compare_at): lấy compare_at của mức thắng nếu lớn hơn giá bán; nếu mức thắng không phải
 *    bảng base thì dùng giá base cao nhất khi lớn hơn giá bán. Không có thì null (không hiển thị giảm giá).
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

        return new SelectedPrice($winner->amount, $compareAt, $winner->priceListId, $winner->priceListCode);
    }
}
