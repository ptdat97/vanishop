<?php

declare(strict_types=1);

namespace Plugin\CostPrice\Database;

use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Modules\Pricing\Contracts\ListPriceReader;
use Plugin\CostPrice\Infrastructure\CostPrices;

/** Giá vốn demo khoảng 40% giá niêm yết, để báo cáo lợi nhuận gộp có số. Set (`VS-S*`) không ghi: Core cộng từ giá vốn các món. */
final class CostPriceDemoContent implements DemoContent
{
    public function __construct(private readonly CostPrices $costs, private readonly VariantDirectory $variants, private readonly ListPriceReader $prices) {}

    public function seed(DemoStore $store): void
    {
        $sets = array_filter(array_keys($store->productImages()), fn (string $code): bool => str_starts_with($code, 'VS-S'));
        $productIds = array_values(array_diff($store->productIds(), $store->activeProductIds(array_values($sets))));
        $variantIds = array_merge(...array_values($this->variants->variantIdsOf($productIds)), ...[[]]);
        $missing = array_values(array_diff($variantIds, array_keys($this->costs->of($variantIds))));
        foreach ($this->prices->forVariants($missing) as $variantId => $price) {
            $this->costs->set($variantId, intdiv($price * 2, 5 * 1_000) * 1_000);
        }
    }

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        return [];
    }
}
