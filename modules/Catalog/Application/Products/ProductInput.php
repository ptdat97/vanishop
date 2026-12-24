<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use DateTimeImmutable;
use Modules\Catalog\Domain\ProductStatus;

final readonly class ProductInput
{
    /**
     * @param  array<string, array<string, string|null>>  $translations  locale => fields
     * @param  list<int>  $categoryIds
     * @param  list<int>|null  $commonMediaIds  null = giữ nguyên, [] = bỏ ảnh chung
     * @param  array<int, mixed>  $attributes  attribute id => int | list<int> | string | bool | null
     */
    public function __construct(
        public string $productCode,
        public string $slug,
        public ProductStatus $status,
        public array $translations,
        public ?DateTimeImmutable $publishedFrom = null,
        public ?DateTimeImmutable $publishedTo = null,
        public array $categoryIds = [],
        public ?int $primaryCategoryId = null,
        public array $attributes = [],
        public ?int $brandId = null,
        /** Theo dõi tồn kho (false = luôn bán được, không cần nhập tồn); null = giữ nguyên (thêm mới: true). */
        public ?bool $trackInventory = null,
        public ?array $commonMediaIds = null,
        /** Dữ liệu hải quan (ADR-061 §8); null = giữ nguyên. */
        public ?ProductCustoms $customs = null,
    ) {}
}
