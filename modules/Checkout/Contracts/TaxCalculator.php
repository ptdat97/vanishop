<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts;

use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.tax.calculators`, chọn theo `vanishop.tax.calculator`). Tách thuế theo từng dòng
 * SAU khi đã trừ giảm giá phân bổ. Chọn qua `core.tax.calculator` (mặc định `vanishop.tax.calculator` của cửa hàng); Core chỉ có `none` làm dự phòng.
 */
#[PluginApi]
interface TaxCalculator
{
    /** Tag extension point: plugin đóng góp qua `contribute(TaxCalculator::TAG, …)`. */
    public const string TAG = 'vani.tax.calculators';

    public function code(): string;

    /**
     * @return array<int, array{rate_bp: int, amount: int}> khoá dòng => thuế suất và tiền thuế (minor unit)
     */
    public function calculate(TotalsContext $context): array;

    /**
     * Thuế suất của phí giao hàng (basis points, 0–10000), tách riêng với hàng hoá. Phí giao đã gồm thuế: Core tính số
     * tiền thuế trên phí khách trả và lưu thuế suất vào đơn.
     */
    public function shippingRateBp(TotalsContext $context): int;

    /**
     * Thuế suất (basis points, 0–10000) Admin cộng vào giá bán nhân viên gõ; 0 = nhân viên nhập giá đã gồm thuế. Chỉ đổi
     * ô nhập: giá lưu, giá khách thấy và cách tính thuế của đơn không đổi.
     */
    public function priceEntryRateBp(): int;
}
