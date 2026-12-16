<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\CollectionPages;
use Modules\Catalog\Contracts\Data\ProductFilters;
use Modules\Shared\Support\LocalizedUrls;

/**
 * Màn hình catalog ghép từ dữ liệu Storefront API đã có (0.5.167) — Blade lấy ở đây thay vì tự ghép trong controller;
 * storefront ngoài ghép cùng cách từ API (api.md §Màn hình ghép):
 * - trang chủ chưa cấu hình khối: `GET /categories` + `GET /brands` + `GET /products?per_page=8`;
 * - trang tất cả danh mục: cây `GET /categories` (làm phẳng), `GET /products?per_page=8` (banner đầu trang là của theme;
 *   client headless có thể lấy ảnh khối `hero` của plugin `vani.storefront-extras` trong `GET /pages/home`);
 * - trang tất cả bộ sưu tập: `GET /collections`, `GET /products?per_page=8`;
 * - trang tất cả thương hiệu: `GET /brands` (nhóm theo chữ cái đầu ở phía client), `GET /products?per_page=8`;
 * - sản phẩm ngừng bán (410 `storefront.product_discontinued`): `GET /products?category={details.category_slug}&per_page=8`.
 */
final readonly class CatalogScreens
{
    /** Số sản phẩm gợi ý/mới của các màn hình trên. */
    public const int SUGGESTED = 8;

    public function __construct(
        private CatalogReader $catalog,
        private CollectionPages $collections,
        private ProductViews $products,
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
     * @return array{categories: list<array{slug: string, name: string, parent_name: string|null, image_url: mixed}>, suggestedProducts: list<array<string, mixed>>}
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

        return [
            'categories' => $categories,
            'suggestedProducts' => $this->suggested($locale, $now),
        ];
    }

    /**
     * @return array{collections: list<array{id: int, slug: string, name: string, description: string|null, image_url: string|null, image_srcset: string}>, suggestedProducts: list<array<string, mixed>>}
     */
    public function collectionsIndex(string $locale, int $now): array
    {
        return [
            'collections' => $this->collections->listed($locale),
            'suggestedProducts' => $this->suggested($locale, $now),
        ];
    }

    /**
     * `brands` giữ thứ tự hiển thị của `GET /brands`; `brandGroups` là cùng danh sách nhóm theo chữ cái đầu ({@see BrandIndex}).
     *
     * @return array{brands: list<array<string, mixed>>, brandGroups: array<string, list<array<string, mixed>>>, suggestedProducts: list<array<string, mixed>>}
     */
    public function brandsIndex(string $locale, int $now): array
    {
        $brands = $this->catalog->brands();

        return [
            'brands' => $brands,
            'brandGroups' => BrandIndex::group($brands),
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

    /**
     * Chỉ cần thẻ sản phẩm: tìm id rồi dựng thẻ, không đếm tổng và không tính bộ lọc như `listing()`.
     *
     * @return list<array<string, mixed>>
     */
    private function suggested(string $locale, int $now, ?string $categorySlug = null): array
    {
        return $this->products->forFilters(new ProductFilters(now: $now, categorySlug: $categorySlug, perPage: self::SUGGESTED), $locale);
    }
}
