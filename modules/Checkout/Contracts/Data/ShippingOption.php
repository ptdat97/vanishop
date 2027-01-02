<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;

/**
 * Phương thức giao và phí khách trả (đã gồm thuế). `taxRateBp` do Core điền ở bước thuế theo TaxCalculator.
 */
#[PluginApi]
final readonly class ShippingOption
{
    public function __construct(
        public string $code,
        public string $label,
        public Money $fee,
        public string $source = 'core',
        public int $taxRateBp = 0,
    ) {}

    public function withTaxRate(int $taxRateBp): self
    {
        return new self($this->code, $this->label, $this->fee, $this->source, $taxRateBp);
    }

    /** Thuế đã gồm trong phí giao. */
    public function tax(): Money
    {
        return $this->fee->includedTax($this->taxRateBp);
    }
}
