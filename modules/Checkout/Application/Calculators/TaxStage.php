<?php

declare(strict_types=1);

namespace Modules\Checkout\Application\Calculators;

use Modules\Checkout\Contracts\Data\Fee;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Contracts\TaxCalculator;
use Modules\Checkout\Contracts\TotalsCalculator;

/**
 * Bước `tax` (800): thuế đã gồm trong giá của từng dòng (TaxCalculator đang chọn), của từng phí và của phí giao.
 */
final class TaxStage implements TotalsCalculator
{
    public function __construct(private readonly TaxCalculator $tax) {}

    public function code(): string
    {
        return 'tax';
    }

    public function priority(): int
    {
        return 800;
    }

    public function calculate(TotalsContext $context): TotalsContext
    {
        $taxes = $this->tax->calculate($context);

        $context = $context->withLines(array_map(
            fn (TotalsLine $line): TotalsLine => $line->withTax($taxes[$line->key]['rate_bp'] ?? 0, $context->money($taxes[$line->key]['amount'] ?? 0)),
            $context->lines,
        ));

        if ($context->shipping !== null) {
            $context = $context->withShipping($context->shipping->withTaxRate(max(0, min(10_000, $this->tax->shippingRateBp($context)))));
        }

        return $context->fees === [] ? $context : $context->withFees($this->feeTaxes($context));
    }

    /**
     * Thuế đã gồm trong phí: phí gắn dòng theo thuế suất của dòng; phí cả đơn theo thuế suất TaxCalculator trả cho một
     * dòng ảo (không sản phẩm, `variantId` 0) mang số tiền phí — với VAT một mức là thuế suất chung của cửa hàng.
     *
     * @return list<Fee>
     */
    private function feeTaxes(TotalsContext $context): array
    {
        $rates = [];
        foreach ($context->lines as $line) {
            $rates[$line->key] = $line->taxRateBp;
        }

        $orderFees = array_filter($context->fees, fn (Fee $fee): bool => $fee->lineKey === null);
        $virtualTaxes = [];
        if ($orderFees !== []) {
            $virtual = [];
            foreach ($orderFees as $index => $fee) {
                $virtual[] = new TotalsLine(key: -1 - $index, variantId: 0, brandId: null, productId: 0, sku: '', name: $fee->label, variantOptions: [], imageUrl: null,
                    quantity: 1, unitPrice: $fee->amount, compareAt: null, subtotal: $fee->amount, discount: $context->money(0));
            }
            $virtualTaxes = $this->tax->calculate($context->withLines($virtual));
        }

        $fees = [];
        foreach ($context->fees as $index => $fee) {
            $rate = $fee->lineKey !== null ? ($rates[$fee->lineKey] ?? 0) : ($virtualTaxes[-1 - $index]['rate_bp'] ?? 0);
            $fees[] = $fee->withTax($rate, $fee->amount->includedTax($rate));
        }

        return $fees;
    }
}
