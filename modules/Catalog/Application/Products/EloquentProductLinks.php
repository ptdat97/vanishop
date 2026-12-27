<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Modules\Catalog\Contracts\ProductLinks;
use Modules\Catalog\Persistence\Models\LinkType;

final readonly class EloquentProductLinks implements ProductLinks
{
    public function __construct(private ProductLinkService $links) {}

    public function forProducts(array $productIds): array
    {
        $linked = $this->links->linkedProductIdsOf($productIds);
        if ($linked === []) {
            return [];
        }

        $codes = LinkType::query()->where('is_active', true)->orderBy('position')->orderBy('id')->pluck('code', 'id');
        $result = [];
        foreach ($linked as $productId => $byType) {
            foreach ($codes as $typeId => $code) {
                if (isset($byType[$typeId])) {
                    $result[$productId][(string) $code] = $byType[$typeId];
                }
            }
        }

        return $result;
    }
}
