<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Modules\Catalog\Contracts\Data\VariantComponent;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Ordering\Contracts\Data\OrderLineComponent;
use Modules\Ordering\Contracts\LineComponents;
use Modules\Pricing\Contracts\ListPriceReader;

final readonly class CatalogLineComponents implements LineComponents
{
    public function __construct(
        private VariantComponents $components,
        private VariantDirectory $variants,
        private ListPriceReader $prices,
    ) {}

    public function snapshot(array $variantIds): array
    {
        $sets = $this->components->of($variantIds);
        if ($sets === []) {
            return [];
        }
        $componentIds = array_values(array_unique(array_map(fn (VariantComponent $component): int => $component->variantId, array_merge(...array_values($sets)))));
        $variants = $this->variants->find($componentIds);
        $prices = $this->prices->forVariants($componentIds);

        return array_map(fn (array $components): array => array_map(function (VariantComponent $component) use ($variants, $prices): OrderLineComponent {
            $variant = $variants[$component->variantId];

            return new OrderLineComponent($variant->id, $variant->productId, $variant->sku, $variant->productName, $component->quantity, $variant->options, $prices[$variant->id] ?? null);
        }, $components), $sets);
    }
}
