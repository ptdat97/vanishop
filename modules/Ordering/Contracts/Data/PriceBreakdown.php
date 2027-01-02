<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * Các tầng giá của đơn (roadmap Phase 8, 0.3.37), tính từ snapshot (không đổi khi catalog/khuyến mãi đổi):
 *
 *   giá niêm yết − giảm giá bán = tạm tính
 *   tạm tính − khuyến mãi tự động − mã giảm giá − giảm khác + phí giao + phí dịch vụ = tổng   (thuế VAT đã gồm trong tổng)
 *
 * "Giảm giá bán" = chênh niêm yết → giá bán của bảng giá sale/thành viên (`priceLists` theo mã bảng giá). "Giảm khác" =
 * bù giá trị hàng trả khi đổi hàng và phần không tách được theo khuyến mãi. Mọi số là đồng (VND).
 */
#[PluginApi]
final readonly class PriceBreakdown
{
    /**
     * @param  list<array{promotion_id: int, name: string, code: ?string, voucher: bool, amount: int, requested_amount: ?int, displaced: list<array{promotion_id: int, name: string, amount: int}>}>  $promotions
     *                                                                                                                                                                                                             `requested_amount`: số đề xuất trước khi kẹp trần giảm (lúc đặt, null = không kẹp); `displaced`: khuyến mãi bị
     *                                                                                                                                                                                                             mã độc quyền thay thế (0.5.198)
     * @param  list<array{code: string, markdown: int}>  $priceLists
     */
    public function __construct(
        public int $listAmount,
        public int $markdown,
        public int $subtotal,
        public int $promotionDiscount,
        public int $voucherDiscount,
        public int $otherDiscount,
        public int $shipping,
        public int $taxIncluded,
        public int $total,
        public array $promotions,
        public array $priceLists,
        /** Phí dịch vụ (khắc tên, gói quà… — FeeProvider, 0.5.185), đã gồm thuế. */
        public int $fees = 0,
        /** @var list<array{code: string, label: string, source: string, order_line_id: ?int, amount: int, tax_rate_bp: int, tax_amount: int}> */
        public array $feeLines = [],
        /**
         * Decision trace của từng dòng lúc đặt (0.5.198): `price` = PriceDecision::toArray() (vì sao có giá bán), `guard` =
         * giảm giá bị chốt chặn checkout cắt. Đơn đặt trước 0.5.198 không có.
         *
         * @var list<array{order_line_id: int, sku: string, price: array<string, mixed>|null, guard: array{requested: int, allowed: int}|null}>
         */
        public array $lineTraces = [],
        /**
         * Khuyến mãi tự động đủ điều kiện nhưng không áp lúc đặt (0.5.199): `reason` = `discount_cap` (mọi dòng đã chạm trần
         * giảm) | `budget_exhausted`; `requested_amount` = mức sẽ giảm.
         *
         * @var list<array{promotion_id: int, name: string, reason: string, requested_amount: int}>
         */
        public array $skippedPromotions = [],
        /** Thuế suất đã gồm trong phí giao (basis points), lưu lúc đặt. */
        public int $shippingTaxRateBp = 0,
    ) {}

    /**
     * Dạng mảng. Mặc định giữ đúng dạng của payload tích hợp (`vanishop.order.v1` → `pricing`); `$withTrace` thêm decision
     * trace (0.5.198: `line_traces`, `requested_amount`/`displaced` của khuyến mãi) cho màn hình nội bộ.
     *
     * @return array<string, mixed>
     */
    public function toArray(bool $withTrace = false): array
    {
        $promotions = $withTrace ? $this->promotions : array_map(
            fn (array $promotion): array => array_intersect_key($promotion, array_flip(['promotion_id', 'name', 'code', 'voucher', 'amount'])),
            $this->promotions,
        );

        return [
            'list_amount' => $this->listAmount, 'markdown' => $this->markdown, 'subtotal' => $this->subtotal,
            'promotion_discount' => $this->promotionDiscount, 'voucher_discount' => $this->voucherDiscount, 'other_discount' => $this->otherDiscount,
            'shipping' => $this->shipping, 'fees' => $this->fees, 'fee_lines' => $this->feeLines, 'tax_included' => $this->taxIncluded, 'total' => $this->total,
            'promotions' => $promotions, 'price_lists' => $this->priceLists,
        ] + ($withTrace ? ['line_traces' => $this->lineTraces, 'skipped_promotions' => $this->skippedPromotions] : []);
    }
}
