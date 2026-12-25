<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Ordering\Domain\LinePromotions;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\Data\PromotionLine;
use Modules\Promotion\Contracts\PromotionEngine;
use Modules\Shared\Domain\Money\Money;

/**
 * Khách yêu cầu bớt hàng (huỷ một phần, order §2.1): phần giảm giá khuyến mãi mà phần hàng còn lại không còn đủ điều
 * kiện (vd. dưới ngưỡng) được thu hồi. Huỷ do lỗi shop thì không gọi lớp này (giữ nguyên ưu đãi cho khách).
 *
 * - Chỉ thu hồi, không bao giờ tăng giảm giá; tổng thu hồi ≤ số tiền của phần vừa huỷ, nên tổng đơn sau huỷ không vượt
 *   tổng trước đó (khách không phải trả nhiều hơn số đã đồng ý).
 * - Dựa trên chi tiết giảm giá theo từng khuyến mãi trên dòng (`order_lines.meta.promotions`, ghi lúc đặt); dòng không
 *   có chi tiết → không thu hồi.
 * - Đơn có hàng đổi sang mẫu khác (order §2.6): mẫu mới được tính vào điều kiện nhưng không được giảm, nên mỗi khuyến mãi chỉ
 *   bị thu hồi phần vượt quá mức mà cả đơn hiện tại được hưởng.
 * - `meta.promotions` lưu số tiền ứng với `meta.promotions_basis_qty` đơn vị; phần còn lại theo tỷ lệ số lượng hiện tại.
 */
final class PromotionClawback
{
    public function __construct(private readonly PromotionEngine $promotions) {}

    /**
     * @param  Collection<int, OrderLine>  $lines  mọi dòng của đơn, ĐÃ trừ phần vừa huỷ (đang khoá trong transaction)
     * @return array{total: int, lines: array<int, int>, promotions: array<int, int>, detail: array<int, array<int, int>>}
     *                                                                                                                     số tiền thu hồi: tổng, theo dòng, theo khuyến mãi, chi tiết dòng => (khuyến mãi => số tiền)
     */
    public function calculate(Order $order, Collection $lines, int $cancelledTotal): array
    {
        $none = ['total' => 0, 'lines' => [], 'promotions' => [], 'detail' => []];
        $promotionIds = DB::table('order_adjustments')->where('order_id', $order->id)->where('type', 'promotion')->orderBy('id')->pluck('meta')
            ->map(fn (mixed $meta): mixed => json_decode((string) $meta, true))
            ->reject(fn (mixed $meta): bool => ($meta['target'] ?? null) === 'shipping')
            ->map(fn (mixed $meta): int => (int) ($meta['promotion_id'] ?? 0))->filter()->unique()->values()->all();
        if ($promotionIds === [] || $cancelledTotal <= 0) {
            return $none;
        }

        $currency = $order->currency_code;
        // Hàng thêm sau khi đặt không tính vào khuyến mãi, nên cũng không được chia phần giảm của hàng cũ khi kiểm tra lại.
        $active = $lines->filter(fn (OrderLine $line): bool => $line->quantity > 0 && ! isset($line->meta[LinePromotions::ADDED]));
        if ($active->isEmpty()) {
            return $none;
        }
        $rechecked = $this->promotions->recheck(new PromotionContext(
            $order->customer_id,
            $currency,
            $active->map(fn (OrderLine $line): PromotionLine => new PromotionLine(
                $line->id, $line->brand_id, (int) ($line->product_id ?? 0), $line->quantity, Money::of($line->unit_amount, $currency), Money::of($line->subtotal_amount, $currency), $line->variant_id,
                $line->compare_at_amount === null ? null : Money::of($line->compare_at_amount, $currency), $line->price_list_code,
            ))->values()->all(),
            [],
            $order->placed_at->getTimestamp(),
        ), $promotionIds, $order->id);

        $byLine = [];
        $byPromotion = [];
        $excess = $active->contains(fn (OrderLine $line): bool => isset($line->meta[LinePromotions::REPLACED])) ? $this->excess($active, $rechecked) : null;
        foreach ($active as $line) {
            $claw = 0;
            foreach ($this->retained($line) as $promotionId => $retained) {
                if (! array_key_exists($promotionId, $rechecked)) {
                    continue; // không kiểm tra lại được → giữ
                }
                $now = ($rechecked[$promotionId][$line->id] ?? Money::zero($currency))->amount;
                $amount = min(max(0, $retained - $now), $line->discount_amount - $claw, $excess[$promotionId] ?? PHP_INT_MAX);
                if ($amount > 0) {
                    if ($excess !== null) {
                        $excess[$promotionId] -= $amount;
                    }
                    $claw += $amount;
                    $byPromotion[$promotionId][$line->id] = $amount;
                }
            }
            if ($claw > 0) {
                $byLine[$line->id] = $claw;
            }
        }

        $total = array_sum($byLine);
        if ($total === 0) {
            return $none;
        }
        if ($total > $cancelledTotal) {
            [$byLine, $byPromotion] = $this->scaleDown($byLine, $byPromotion, $cancelledTotal);
            $total = $cancelledTotal;
        }

        $detail = [];
        foreach ($byPromotion as $promotionId => $perLine) {
            foreach (array_filter($perLine) as $lineId => $amount) {
                $detail[$lineId][$promotionId] = $amount;
            }
        }

        return [
            'total' => $total,
            'lines' => $byLine,
            'promotions' => array_filter(array_map(fn (array $perLine): int => array_sum($perLine), $byPromotion)),
            'detail' => $detail,
        ];
    }

    /**
     * Phần giảm giá đang giữ vượt quá mức cả đơn hiện tại được hưởng, theo từng khuyến mãi.
     *
     * @param  Collection<int, OrderLine>  $lines
     * @param  array<int, array<int, Money>>  $rechecked
     * @return array<int, int> promotion id => số tiền
     */
    private function excess(Collection $lines, array $rechecked): array
    {
        $excess = [];
        foreach ($this->currentByPromotion($lines) as $promotionId => $retained) {
            $excess[$promotionId] = max(0, $retained - array_sum(array_map(fn (Money $amount): int => $amount->amount, $rechecked[$promotionId] ?? [])));
        }

        return $excess;
    }

    /**
     * Trừ phần thu hồi vào các dòng; chưa lưu.
     *
     * @param  Collection<int, OrderLine>  $lines  theo id
     * @param  array{total: int, lines: array<int, int>, promotions: array<int, int>, detail: array<int, array<int, int>>}  $clawback
     * @return int thuế tăng thêm
     */
    public function apply(Order $order, Collection $lines, array $clawback): int
    {
        $addedTax = 0;
        foreach ($clawback['lines'] as $lineId => $amount) {
            $line = $lines->get($lineId);
            $total = $line->total_amount + $amount;
            // Thuế theo tỷ lệ thành tiền (đúng cho VAT đã gồm trong giá); dòng đang 0đ → tính VAT đã gồm theo thuế suất.
            $tax = $line->total_amount > 0
                ? intdiv(2 * $line->tax_amount * $total + $line->total_amount, 2 * $line->total_amount)
                : Money::of($total, $order->currency_code)->includedTax($line->tax_rate_bp)->amount;
            $addedTax += $tax - $line->tax_amount;
            $line->fill([
                'discount_amount' => $line->discount_amount - $amount, 'total_amount' => $total, 'tax_amount' => $tax,
                'meta' => $this->lineMetaAfter($line, $clawback['detail'][$lineId] ?? []),
            ]);
        }

        return $addedTax;
    }

    /**
     * Ghi điều chỉnh thu hồi và cập nhật ngân sách, lượt dùng khuyến mãi theo giảm giá còn thực sự trên đơn.
     *
     * @param  Collection<int, OrderLine>  $lines  đã trừ phần thu hồi
     * @param  array{total: int, lines: array<int, int>, promotions: array<int, int>, detail: array<int, array<int, int>>}  $clawback
     * @param  string  $code  mã lần huỷ hoặc lần sửa
     */
    public function record(Order $order, Collection $lines, array $clawback, int $addedTax, string $code): void
    {
        if ($clawback['total'] > 0) {
            DB::table('order_adjustments')->insert([
                'order_id' => $order->id, 'type' => 'promotion_clawback', 'source' => 'core', 'code' => $code,
                'label' => __('ordering::texts.order_commands.revoke_promotions_no_longer_qualify'), 'amount' => $clawback['total'],
                'meta' => json_encode(['lines' => $clawback['lines'], 'promotions' => $clawback['promotions'], 'tax' => $addedTax], JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->promotions->adjustUsage($order->id, $this->currentByPromotion($lines));
    }

    /**
     * Ghi lại giảm giá còn lại theo từng khuyến mãi trên dòng sau khi thu hồi (để lần huỷ sau tính đúng).
     *
     * @param  array<int, int>  $clawedByPromotion  promotion id => số tiền thu hồi trên dòng này
     * @return array<string, mixed> meta mới của dòng
     */
    private function lineMetaAfter(OrderLine $line, array $clawedByPromotion): array
    {
        $current = $this->retained($line);
        // Đề xuất trước trần (0.5.199) đổi sang cùng mốc số lượng mới. Khuyến mãi bị thu hồi trên dòng thì bỏ: phần giảm
        // còn lại do kiểm tra lại điều kiện quyết định, không còn là "bị kẹp trần".
        $requested = array_diff_key(LinePromotions::requested($line->meta, $line->quantity, $line->cancelled_quantity), array_filter($clawedByPromotion));
        foreach ($clawedByPromotion as $promotionId => $amount) {
            $current[$promotionId] = max(0, ($current[$promotionId] ?? 0) - $amount);
        }

        return [...(array) $line->meta, 'promotions' => $current, 'promotions_requested' => $requested, 'promotions_basis_qty' => $line->quantity];
    }

    /**
     * Giảm giá còn lại của từng khuyến mãi trên cả đơn (sau khi đã cập nhật dòng) — để Promotion cập nhật lượt dùng/ngân
     * sách. Rỗng khi đơn không có chi tiết theo dòng.
     *
     * @param  Collection<int, OrderLine>  $lines
     * @return array<int, int> promotion id => số tiền
     */
    private function currentByPromotion(Collection $lines): array
    {
        $current = [];
        foreach ($lines as $line) {
            foreach ($this->retained($line) as $promotionId => $amount) {
                $current[$promotionId] = ($current[$promotionId] ?? 0) + $amount;
            }
        }

        return $current;
    }

    /**
     * @return array<int, int>
     */
    private function retained(OrderLine $line): array
    {
        return LinePromotions::current($line->meta, $line->quantity, $line->cancelled_quantity);
    }

    /**
     * Thu nhỏ theo tỷ lệ cho vừa trần; phần dư do làm tròn dồn vào các mục đầu.
     *
     * @param  array<int, int>  $byLine
     * @param  array<int, array<int, int>>  $byPromotion
     * @return array{0: array<int, int>, 1: array<int, array<int, int>>}
     */
    private function scaleDown(array $byLine, array $byPromotion, int $cap): array
    {
        $total = array_sum($byLine);
        $scaled = [];
        $entries = [];
        foreach ($byPromotion as $promotionId => $perLine) {
            foreach ($perLine as $lineId => $amount) {
                $value = intdiv($amount * $cap, $total);
                $scaled[$promotionId][$lineId] = $value;
                $entries[] = [$promotionId, $lineId, $amount - $value];
            }
        }
        $left = $cap - array_sum(array_map('array_sum', $scaled));
        foreach ($entries as [$promotionId, $lineId, $room]) {
            if ($left <= 0) {
                break;
            }
            $add = min($left, $room);
            $scaled[$promotionId][$lineId] += $add;
            $left -= $add;
        }

        $lines = [];
        foreach ($scaled as $perLine) {
            foreach ($perLine as $lineId => $amount) {
                $lines[$lineId] = ($lines[$lineId] ?? 0) + $amount;
            }
        }

        return [array_filter($lines), $scaled];
    }
}
