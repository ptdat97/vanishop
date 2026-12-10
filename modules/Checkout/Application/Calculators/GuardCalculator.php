<?php

declare(strict_types=1);

namespace Modules\Checkout\Application\Calculators;

use Illuminate\Support\Facades\Log;
use Modules\Checkout\Contracts\Data\ShippingOption;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Contracts\TotalsCalculator;
use Modules\Pricing\Contracts\Data\DiscountCap;
use Modules\Tenancy\Contracts\Settings;

/**
 * Chốt chặn (790, trước thuế để thuế tính trên số đã kẹp): mọi giảm giá — kể cả của calculator plugin (300–399) và hook
 * `vani.service.checkout.totals`, vốn không đi qua engine khuyến mãi — được kẹp lại:
 * - giảm giá dòng ≥ 0 và ≤ thành tiền dòng;
 * - tổng giảm của dòng (giảm bằng giá so với giá gốc + giảm giá dòng) ≤ trần giảm của cửa hàng ({@see DiscountCap}),
 *   cùng công thức với trần của engine khuyến mãi nên mức giảm hợp lệ không bị đụng;
 * - phí giao ≥ 0.
 */
final class GuardCalculator implements TotalsCalculator
{
    public const int PRIORITY = 790;

    public function __construct(private readonly Settings $settings) {}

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
        $capBasisPoints = DiscountCap::basisPoints($this->settings->get('core', DiscountCap::SETTING));
        $context = $context->withLines(array_map(function (TotalsLine $line) use ($context, $capBasisPoints): TotalsLine {
            $clamped = max(0, min($line->discount->amount, $line->subtotal->amount, $this->capRoom($line, $capBasisPoints)));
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

    /**
     * Phần giảm giá dòng còn được phép theo trần: trần × thành tiền theo giá gốc − phần đã giảm bằng giá.
     */
    private function capRoom(TotalsLine $line, int $capBasisPoints): int
    {
        $discountedByPrice = $line->compareAt !== null && $line->compareAt->greaterThan($line->unitPrice);
        $reference = $discountedByPrice ? $line->compareAt->multiply($line->quantity) : $line->subtotal;
        $ceiling = $reference->percentage($capBasisPoints, \RoundingMode::TowardsZero);

        return max(0, $ceiling->amount - max(0, $reference->amount - $line->subtotal->amount));
    }
}
