<?php

namespace Tests\Support\SampleMarket;

use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\TaxCalculator;

/**
 * Thuế 10% đã gồm trong giá, mang mã mặc định của cấu hình `vanishop.tax.calculator`.
 */
final class SampleInclusiveTax implements TaxCalculator
{
    private const int RATE_BP = 1_000;

    public function code(): string
    {
        return 'vn_vat_inclusive';
    }

    public function calculate(TotalsContext $context): array
    {
        $taxes = [];
        foreach ($context->lines as $line) {
            $taxes[$line->key] = ['rate_bp' => self::RATE_BP, 'amount' => $line->total()->includedTax(self::RATE_BP)->amount];
        }

        return $taxes;
    }

    public function shippingRateBp(TotalsContext $context): int
    {
        return self::RATE_BP;
    }

    public function priceEntryRateBp(): int
    {
        return 0;
    }
}
