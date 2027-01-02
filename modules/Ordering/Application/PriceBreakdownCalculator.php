<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Modules\Ordering\Contracts\Data\PriceBreakdown;
use Modules\Ordering\Domain\LinePromotions;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderAdjustment;
use Modules\Ordering\Persistence\Models\OrderFee;
use Modules\Ordering\Persistence\Models\OrderLine;

/**
 * Tách tầng giá của đơn từ snapshot (PriceBreakdown). Theo dòng: giá niêm yết = `compare_at` (nếu cao hơn giá bán) × số
 * lượng hiện tại; giảm giá bán = niêm yết − tạm tính; giảm giá của dòng chia theo khuyến mãi (`meta.promotions`), loại
 * mã giảm giá nếu adjustment `promotion` của khuyến mãi đó có voucher. Phần dư do làm tròn dồn vào khuyến mãi lớn nhất
 * của dòng; giảm giá không tách được theo khuyến mãi (vd. đơn đổi hàng) → "giảm khác".
 * Decision trace (0.5.198): `meta.pricing_trace` của dòng, `requested_amount`/`displaced` của adjustment lúc đặt.
 */
final class PriceBreakdownCalculator
{
    public function for(Order $order): PriceBreakdown
    {
        $order->loadMissing(['lines', 'adjustments', 'fees']);

        /** @var array<int, array{name: string, code: ?string, voucher: bool, requested_amount: ?int, displaced: list<array{promotion_id: int, name: string, amount: int}>}> $known */
        $known = [];
        foreach ($order->adjustments as $adjustment) {
            /** @var OrderAdjustment $adjustment */
            $promotionId = (int) ($adjustment->meta['promotion_id'] ?? 0);
            if ($adjustment->type === 'promotion' && $promotionId > 0) {
                $known[$promotionId] = ['name' => $adjustment->label, 'code' => $adjustment->code, 'voucher' => ($adjustment->meta['voucher_id'] ?? null) !== null,
                    'requested_amount' => isset($adjustment->meta['requested_amount']) ? (int) $adjustment->meta['requested_amount'] : null,
                    'displaced' => array_values((array) ($adjustment->meta['displaced'] ?? []))];
            }
        }

        $list = 0;
        $subtotal = 0;
        $other = 0;
        $byPromotion = [];
        /** @var array<int, int> $requestedByPromotion đề xuất trước trần theo số lượng hiện tại (0.5.199) */
        $requestedByPromotion = [];
        $perLineRequested = false;
        $markdownByList = [];
        $lineTraces = [];
        $cappedPromotions = [];
        foreach ($order->lines as $line) {
            /** @var OrderLine $line */
            $trace = (array) ($line->meta['pricing_trace'] ?? []);
            if ($trace !== []) {
                $lineTraces[] = ['order_line_id' => $line->id, 'sku' => $line->sku, 'price' => $trace['price'] ?? null, 'guard' => $trace['guard'] ?? null];
            }
            $unitList = $line->compare_at_amount !== null && $line->compare_at_amount > $line->unit_amount ? $line->compare_at_amount : $line->unit_amount;
            $lineList = max($unitList * $line->quantity, $line->subtotal_amount);
            $list += $lineList;
            $subtotal += $line->subtotal_amount;
            if ($lineList > $line->subtotal_amount && $line->price_list_code !== null) {
                $markdownByList[$line->price_list_code] = ($markdownByList[$line->price_list_code] ?? 0) + $lineList - $line->subtotal_amount;
            }

            if (! LinePromotions::known($line->meta)) {
                $other += $line->discount_amount;

                continue;
            }
            $shares = array_filter(LinePromotions::current($line->meta, $line->quantity, $line->cancelled_quantity));
            $residual = $line->discount_amount - array_sum($shares);
            if ($shares !== [] && $residual !== 0) {
                $largest = array_search(max($shares), $shares, true);
                $shares[$largest] += $residual;
                $residual = 0;
            }
            $other += $residual;
            foreach ($shares as $promotionId => $amount) {
                $byPromotion[$promotionId] = ($byPromotion[$promotionId] ?? 0) + $amount;
            }
            $perLineRequested = $perLineRequested || array_key_exists('promotions_requested', (array) $line->meta);
            $requested = LinePromotions::requested($line->meta, $line->quantity, $line->cancelled_quantity);
            foreach ($requested + $shares as $promotionId => $amount) {
                $requestedByPromotion[$promotionId] = ($requestedByPromotion[$promotionId] ?? 0) + $amount;
            }
            foreach (array_keys($requested) as $promotionId) {
                $cappedPromotions[$promotionId] = true;
            }
        }

        $promotions = [];
        $promotionDiscount = 0;
        $voucherDiscount = 0;
        foreach ($byPromotion as $promotionId => $amount) {
            $info = $known[$promotionId] ?? ['name' => __('ordering::texts.price_breakdown_calculator.promotion_promotion_id', ['promotion_id' => $promotionId]), 'code' => null, 'voucher' => false, 'requested_amount' => null, 'displaced' => []];
            // Đơn từ 0.5.199: đề xuất trước trần tính lại theo số lượng hiện tại (huỷ một phần); đơn 0.5.198 giữ số lúc đặt.
            if ($perLineRequested) {
                $requested = $requestedByPromotion[$promotionId] ?? 0;
                $info['requested_amount'] = isset($cappedPromotions[$promotionId]) && $requested > $amount ? $requested : null;
            }
            $promotions[] = ['promotion_id' => $promotionId, ...$info, 'amount' => $amount];
            if ($info['voucher']) {
                $voucherDiscount += $amount;
            } else {
                $promotionDiscount += $amount;
            }
        }

        return new PriceBreakdown(
            listAmount: $list,
            markdown: $list - $subtotal,
            subtotal: $subtotal,
            promotionDiscount: $promotionDiscount,
            voucherDiscount: $voucherDiscount,
            otherDiscount: $other,
            shipping: $order->shipping_amount,
            fees: $order->fee_amount,
            feeLines: $order->fees->map(fn (OrderFee $fee): array => [
                'code' => $fee->code, 'label' => $fee->label, 'source' => $fee->source, 'order_line_id' => $fee->order_line_id, 'amount' => $fee->amount, 'tax_rate_bp' => $fee->tax_rate_bp, 'tax_amount' => $fee->tax_amount,
            ])->values()->all(),
            taxIncluded: $order->tax_amount,
            total: $order->total_amount,
            promotions: $promotions,
            priceLists: array_map(fn (string $code, int $markdown): array => ['code' => $code, 'markdown' => $markdown], array_keys($markdownByList), $markdownByList),
            lineTraces: $lineTraces,
            skippedPromotions: array_values((array) ($order->meta['pricing_trace']['skipped_promotions'] ?? [])),
            shippingTaxRateBp: $order->shipping_tax_rate_bp,
        );
    }
}
