<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts\Data;

use Modules\Checkout\Contracts\FeeProvider;
use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;

/**
 * Phí cộng vào tổng đơn (khắc tên, gói quà…), do {@see FeeProvider} trả về. `amount` > 0 và
 * đã gồm thuế. `lineKey` gắn phí với một dòng (huỷ/trả dòng thì phí giảm theo số lượng); null = phí của cả đơn.
 * Khuyến mãi không giảm vào phí. `refundable` = hoàn phí khi khách trả hàng của dòng (mặc định không).
 *
 * `source`, `taxRateBp`, `tax` do Core điền (plugin sở hữu provider; thuế theo dòng gắn hoặc theo TaxCalculator).
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
final readonly class Fee
{
    /**
     * @param  array<string, scalar|null>  $meta
     */
    public function __construct(
        public string $code,
        public string $label,
        public Money $amount,
        public ?int $lineKey = null,
        public bool $refundable = false,
        public array $meta = [],
        public ?string $source = null,
        public int $taxRateBp = 0,
        public ?Money $tax = null,
    ) {}

    public function withSource(string $source): self
    {
        return new self($this->code, $this->label, $this->amount, $this->lineKey, $this->refundable, $this->meta, $source, $this->taxRateBp, $this->tax);
    }

    public function withTax(int $rateBp, Money $tax): self
    {
        return new self($this->code, $this->label, $this->amount, $this->lineKey, $this->refundable, $this->meta, $this->source, $rateBp, $tax);
    }
}
