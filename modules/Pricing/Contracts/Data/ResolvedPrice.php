<?php

declare(strict_types=1);

namespace Modules\Pricing\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;

#[PluginApi]
final readonly class ResolvedPrice
{
    public function __construct(
        public int $variantId,
        public Money $amount,
        public ?Money $compareAt,
        public ?int $discountPercent,
        public string $priceListCode,
        /** Vì sao có giá này (0.5.198). Strategy/plugin không điền thì PriceResolver điền lý do `strategy`. */
        public ?PriceDecision $decision = null,
    ) {}

    public function withDecision(PriceDecision $decision): self
    {
        return new self($this->variantId, $this->amount, $this->compareAt, $this->discountPercent, $this->priceListCode, $decision);
    }
}
