<?php

declare(strict_types=1);

namespace Modules\Checkout\Application\Calculators;

use Illuminate\Support\Facades\Log;
use Modules\Checkout\Application\LineDiscountAllowance;
use Modules\Checkout\Contracts\Data\ShippingOption;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Contracts\TotalsCalculator;

/**
 * Chốt chặn (790, trước thuế để thuế tính trên số đã kẹp): mọi giảm giá — kể cả của calculator plugin (300–399) và hook
 * `vani.service.checkout.totals`, vốn không đi qua engine khuyến mãi — được kẹp lại:
 * - giảm giá dòng ≥ 0 và ≤ thành tiền dòng;
 * - tổng giảm của dòng (giảm bằng giá so với giá gốc + giảm giá dòng) ≤ trần giảm của cửa hàng,
 *   tính ở {@see LineDiscountAllowance} (plugin đọc trước qua contract `DiscountAllowance`);
 * - phí giao ≥ 0.
 */
final class GuardCalculator implements TotalsCalculator
{
    public const int PRIORITY = 790;

    public function __construct(private readonly LineDiscountAllowance $allowance) {}

    public function code(): string
    {
        return 'guard';
    }

    public function priority(): int
    {
        return self::PRIORITY;
    }

    public function calculate(TotalsContext $context): TotalsContext
    {
        $context = $context->withLines(array_map(function (TotalsLine $line) use ($context): TotalsLine {
            $clamped = max(0, min($line->discount->amount, $this->allowance->limit($line)->amount));
            if ($clamped !== $line->discount->amount) {
                Log::warning('Totals guard: giảm giá dòng vượt giới hạn, đã cắt.', ['variant_id' => $line->variantId, 'discount' => $line->discount->amount, 'subtotal' => $line->subtotal->amount, 'allowed' => $clamped]);

                return $line->withClampedDiscount($context->money($clamped));
            }

            return $line;
        }, $context->lines));

        $shipping = $context->shipping;
        if ($shipping !== null && $shipping->fee->amount < 0) {
            Log::warning('Totals guard: phí giao âm, đã đưa về 0.', ['method' => $shipping->code, 'fee' => $shipping->fee->amount]);
            $context = $context->withShipping(new ShippingOption($shipping->code, $shipping->label, $context->money(0), $shipping->source), $context->shippingOptions);
        }

        return $context;
    }
}
