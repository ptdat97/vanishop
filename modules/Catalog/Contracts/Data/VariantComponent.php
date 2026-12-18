<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts\Data;

/**
 * Một SKU thành phần của set (ADR-059). `quantity`: số lượng trong một set; `active`: SKU thành phần còn bán.
 */
final readonly class VariantComponent
{
    public function __construct(
        public int $variantId,
        public int $quantity,
        public bool $active,
    ) {}
}
