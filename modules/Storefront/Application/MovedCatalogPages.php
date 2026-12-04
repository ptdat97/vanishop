<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Catalog\Contracts\CatalogReader;

/**
 * Link catalog không còn mở được bằng slug đang dùng: slug đã đổi ở Admin (trang Blade 301, Storefront API
 * `storefront.slug_moved`) hoặc sản phẩm ngừng bán (Blade 410 kèm gợi ý, API `storefront.product_discontinued`).
 * Blade và API dùng chung lớp này để hai kênh trả cùng kết quả (R37, G16).
 */
final readonly class MovedCatalogPages
{
    public function __construct(private CatalogReader $catalog, private ProductViews $products) {}

    /** Slug hiện tại của sản phẩm khi `$slug` là slug cũ và sản phẩm còn hiển thị; null nếu không. */
    public function product(string $slug, string $locale, int $now): ?string
    {
        $current = $this->catalog->slugRedirect(CatalogReader::SLUG_PRODUCT, $slug, $locale);

        return $current !== null && $current !== $slug && $this->products->detail($current, $locale, $now) !== null ? $current : null;
    }

    public function category(string $slug, string $locale): ?string
    {
        $current = $this->catalog->slugRedirect(CatalogReader::SLUG_CATEGORY, $slug, $locale);

        return $current !== null && $current !== $slug && $this->catalog->category($current, $locale) !== null ? $current : null;
    }

    public function brand(string $slug, string $locale): ?string
    {
        $current = $this->catalog->slugRedirect(CatalogReader::SLUG_BRAND, $slug, $locale);

        return $current !== null && $current !== $slug && $this->catalog->brand($current) !== null ? $current : null;
    }

    /**
     * Sản phẩm ngừng bán (lưu trữ) theo slug, kể cả slug cũ của nó (L44).
     *
     * @return array{name: string, category_slug: string|null}|null
     */
    public function discontinuedProduct(string $slug, string $locale): ?array
    {
        $current = $this->catalog->slugRedirect(CatalogReader::SLUG_PRODUCT, $slug, $locale);

        return $this->catalog->discontinuedProduct($current ?? $slug, $locale);
    }
}
