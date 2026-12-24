<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

/**
 * Dữ liệu hải quan nhập ở form sản phẩm; null = chưa nhập.
 */
final readonly class ProductCustoms
{
    public function __construct(
        public ?string $hsCode = null,
        public ?string $originCountry = null,
        public ?string $description = null,
    ) {}
}
