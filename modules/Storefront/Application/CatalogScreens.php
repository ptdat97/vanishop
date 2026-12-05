<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Data\ProductFilters;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Application\Builder\BuilderEngine;

/**
 * Màn hình catalog ghép từ dữ liệu Storefront API đã có (0.5.167) — Blade lấy ở đây thay vì tự ghép trong controller;
 * storefront ngoài ghép cùng cách từ API (api.md §Màn hình ghép):
 * - trang chủ chưa cấu hình khối: `GET /categories` + `GET /brands` + `GET /products?per_page=8`;
 * - trang tất cả danh mục: cây `GET /categories` (làm phẳng), ảnh khối `hero` đầu tiên của `GET /pages/home`,
 *   `GET /products?per_page=8`;
 * - sản phẩm ngừng bán (410 `storefront.product_discontinued`): `GET /products?category={details.category_slug}&per_page=8`.
 */
final readonly class CatalogScreens
{
    /** Số sản phẩm gợi ý/mới của các màn hình trên. */
    public const int SUGGESTED = 8;

    public function __construct(
        private CatalogReader $catalog,
        private ProductViews $products,
        private BuilderEngine $builder,
        private PageBlocks $pageBlocks,
    ) {}

    /**
     * @return array{categories: list<array<string, mixed>>, brands: list<array<string, mixed>>, newest: list<array<string, mixed>>}
     */
    public function homeFallback(string $locale, int $now): array
    {
        return [
            'categories' => $this->catalog->categoryTree($locale),
            'brands' => $this->catalog->brands(),
            'newest' => $this->suggested($locale, $now),
        ];
    }

    /**
     * @return array{categories: list<array{slug: string, name: string, parent_name: string|null, image_url: mixed}>, bannerImage: mixed, bannerImageSrcset: mixed, suggestedProducts: list<array<string, mixed>>}
     */
    public function categoriesIndex(string $locale, int $now): array
    {
        $categories = [];
        $flatten = function (array $nodes, ?string $parentName = null) use (&$flatten, &$categories): void {
            foreach ($nodes as $node) {
                $categories[] = [
                    'slug' => (string) $node['slug'],
                    'name' => (string) $node['name'],
                    'parent_name' => $parentName,
                    'image_url' => $node['image_url'] ?? null,
                ];
                $flatten((array) ($node['children'] ?? []), (string) $node['name']);
            }
        };
        $flatten($this->catalog->categoryTree($locale));

        $heroBlock = collect($this->builder->blocks() ?? [])->firstWhere('type', 'hero');
        $banner = $heroBlock === null ? [] : ($this->pageBlocks->resolve([$heroBlock])[0]['data'] ?? []);

        return [
            'categories' => $categories,
            'bannerImage' => $banner['imageUrl'] ?? null,
            'bannerImageSrcset' => $banner['imageSrcset'] ?? null,
            'suggestedProducts' => $this->suggested($locale, $now),
        ];
    }

    /**
     * Trang 410 của sản phẩm ngừng bán: tên, link danh mục, gợi ý cùng danh mục (L44).
     *
     * @param  array{name: string, category_slug: string|null}  $product  {@see CatalogPage::$discontinued}
     * @return array{name: string, categoryUrl: string|null, suggestedProducts: list<array<string, mixed>>}
     */
    public function discontinued(array $product, string $locale, int $now): array
    {
        return [
            'name' => $product['name'],
            'categoryUrl' => $product['category_slug'] === null ? null : LocalizedUrls::route('storefront.category', $product['category_slug']),
            'suggestedProducts' => $this->suggested($locale, $now, $product['category_slug']),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function suggested(string $locale, int $now, ?string $categorySlug = null): array
    {
        return $this->products->listing(new ProductFilters(now: $now, categorySlug: $categorySlug, perPage: self::SUGGESTED), $locale, $now)['items'];
    }
}
