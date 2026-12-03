<?php

declare(strict_types=1);

namespace Modules\Promotion\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;

#[PluginApi]
final readonly class PromotionContext
{
    /**
     * `attributes[...]`: mã sắp được tính thử trong cùng request (ví mã ở trang giỏ, 0.5.130) — engine tra voucher của cả
     * danh sách một lần thay vì mỗi mã một lần. Chỉ là gợi ý đọc trước, không đổi kết quả.
     */
    public const string VOUCHER_LOOKAHEAD = 'voucher_lookahead';

    /**
     * @param  list<PromotionLine>  $lines
     * @param  list<string>  $voucherCodes
     * @param  array<string, mixed>  $attributes  dữ liệu bổ sung (vd. mã giới thiệu, UTM) do plugin đặt
     */
    public function __construct(
        public ?int $customerId,
        public string $currencyCode,
        public array $lines,
        public array $voucherCodes,
        public int $now,
        public array $attributes = [],
        public ?PromotionShipping $shipping = null,
        public ?PromotionResult $merchandisePromotions = null,
        public bool $deferShippingVouchers = false,
    ) {}

    public function subtotal(): Money
    {
        $total = Money::zero($this->currencyCode);
        foreach ($this->lines as $line) {
            $total = $total->add($line->subtotal);
        }

        return $total;
    }

    public function line(int $key): ?PromotionLine
    {
        foreach ($this->lines as $line) {
            if ($line->key === $key) {
                return $line;
            }
        }

        return null;
    }
}
