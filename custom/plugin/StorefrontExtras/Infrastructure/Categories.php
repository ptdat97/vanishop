<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure;

use Modules\Catalog\Contracts\CatalogReader;

/** Danh mục đang hiển thị ở mọi cấp, theo id (danh mục cha đứng trước danh mục con). */
final class Categories
{
    public function __construct(private readonly CatalogReader $catalog) {}

    /**
     * @return array<int, array{id: int, name: string, slug: string, image_url: ?string, children: list<array<string, mixed>>}>
     */
    public function all(string $locale): array
    {
        $categories = [];
        $visit = function (array $nodes) use (&$visit, &$categories): void {
            foreach ($nodes as $node) {
                $categories[$node['id']] = array_intersect_key($node, array_flip(['id', 'name', 'slug', 'image_url', 'children']));
                $visit($node['children']);
            }
        };
        $visit($this->catalog->categoryTree($locale));

        return $categories;
    }
}
