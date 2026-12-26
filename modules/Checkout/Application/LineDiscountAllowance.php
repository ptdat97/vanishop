<?php

declare(strict_types=1);

namespace Modules\Checkout\Application;

use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Contracts\DiscountAllowance;
use Modules\Pricing\Contracts\Data\DiscountCap;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;

/**
 * Giới hạn giảm giá của dòng: không quá thành tiền, và tổng giảm (bằng giá so với giá gốc + giảm giá dòng) không quá trần
 * giảm của cửa hàng ({@see DiscountCap}) — cùng công thức với trần của engine khuyến mãi.
 */
final class LineDiscountAllowance implements DiscountAllowance
{
    public function __construct(private readonly Settings $settings) {}

    public function remaining(TotalsLine $line): Money
    {
        return Money::of(max(0, $this->limit($line)->amount - $line->discount->amount), $line->subtotal->currency);
    }

    /** Giảm giá dòng tối đa: trần × thành tiền theo giá gốc − phần đã giảm bằng giá. */
    public function limit(TotalsLine $line): Money
    {
        $discountedByPrice = $line->compareAt !== null && $line->compareAt->greaterThan($line->unitPrice);
        $reference = $discountedByPrice ? $line->compareAt->multiply($line->quantity) : $line->subtotal;
        $ceiling = $reference->percentage(DiscountCap::basisPoints($this->settings), \RoundingMode::TowardsZero);
        $room = $ceiling->amount - max(0, $reference->amount - $line->subtotal->amount);

        return Money::of(max(0, min($line->subtotal->amount, $room)), $line->subtotal->currency);
    }
}
