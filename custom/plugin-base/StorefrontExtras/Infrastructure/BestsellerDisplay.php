<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure;

use Modules\Storefront\Contracts\Data\Badge;
use Modules\Storefront\Contracts\StorefrontDisplay;

/** Nhãn "Bán chạy" ở thẻ và trang sản phẩm, theo `extensions.bestsellers` vừa gắn ({@see BestsellerBadgeEnricher}). */
final class BestsellerDisplay implements StorefrontDisplay
{
    public function resources(): array
    {
        return ['product_card', 'product'];
    }

    public function display(string $resource, array $items, string $locale): array
    {
        $marked = array_filter($items, fn (array $item): bool => $item['extensions']['bestsellers']['bestseller'] ?? false);

        return array_fill_keys(array_column($marked, 'id'), [new Badge('bestseller', __('vani-storefront-extras::storefront.bestseller'), 'primary')]);
    }
}
