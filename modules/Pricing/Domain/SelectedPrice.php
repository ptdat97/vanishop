<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain;

use Modules\Pricing\Contracts\Data\PriceDecision;
use Modules\Shared\Domain\Money\Money;

final readonly class SelectedPrice
{
    public function __construct(
        public Money $amount,
        public ?Money $compareAt,
        public int $priceListId,
        public string $priceListCode,
        /** Lý do mức thắng thắng (PriceDecision::REASON_*). */
        public string $reason = PriceDecision::REASON_ONLY_PRICE,
        /** @var list<array{price_list_code: string, type: string, priority: int, amount: int, compare_at: ?int, outcome: string}> mức đã xét theo hạng */
        public array $candidates = [],
    ) {}

    /**
     * % giảm so với giá gốc, làm tròn xuống (không phóng đại mức giảm). null khi không có giá gốc.
     */
    public function discountPercent(): ?int
    {
        if ($this->compareAt === null || ! $this->compareAt->greaterThan($this->amount)) {
            return null;
        }

        return intdiv(($this->compareAt->amount - $this->amount->amount) * 100, $this->compareAt->amount);
    }
}
