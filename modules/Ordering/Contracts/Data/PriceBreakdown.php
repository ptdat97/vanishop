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
     * @param  list<array{promotion_id: int, name: string, code: ?string, voucher: bool, amount: int}>  $promotions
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
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'list_amount' => $this->listAmount, 'markdown' => $this->markdown, 'subtotal' => $this->subtotal,
            'promotion_discount' => $this->promotionDiscount, 'voucher_discount' => $this->voucherDiscount, 'other_discount' => $this->otherDiscount,
            'shipping' => $this->shipping, 'fees' => $this->fees, 'fee_lines' => $this->feeLines, 'tax_included' => $this->taxIncluded, 'total' => $this->total,
            'promotions' => $this->promotions, 'price_lists' => $this->priceLists,
        ];
    }
}
