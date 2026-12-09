<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts\Data;

/**
 * Phí của đơn (Checkout FeeProvider, 0.5.185): khắc tên, gói quà… `lineIndex` = vị trí dòng trong `OrderDraft::$lines`
 * (null = phí cả đơn). Số tiền đã gồm thuế.
 */
final readonly class OrderFeeDraft
{
    /**
     * @param  array<string, scalar|null>  $meta
     */
    public function __construct(
        public string $source,
        public string $code,
        public string $label,
        public int $amount,
        public int $taxRateBp,
        public int $taxAmount,
        public ?int $lineIndex = null,
        public bool $refundable = false,
        public array $meta = [],
    ) {}
}
