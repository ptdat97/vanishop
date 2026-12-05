<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Catalog\Contracts\CatalogReader;

/**
 * Tìm trang catalog (sản phẩm, danh mục, thương hiệu) theo slug — một nguồn cho Blade và Storefront API (R37, G16; gom
 * từ hai kênh ở 0.5.167). Kết quả {@see CatalogPage}: có trang; slug đã đổi ở Admin (Blade 301, API
 * `storefront.slug_moved`); sản phẩm ngừng bán (Blade 410 kèm gợi ý, API `storefront.product_discontinued`); không có.
 * Kênh chỉ ánh xạ kết quả sang HTTP.
 */
final readonly class CatalogPageResolver
{
    public function __construct(private CatalogReader $catalog, private ProductViews $products) {}

    /** Sản phẩm: `ProductViews::detail`; slug cũ của sản phẩm còn hiển thị → moved; lưu trữ (kể cả slug cũ, L44) → discontinued. */
    public function product(string $slug, string $locale, int $now): CatalogPage
    {
        $product = $this->products->detail($slug, $locale, $now);
        if ($product !== null) {
            return CatalogPage::found($product);
        }
        $current = $this->catalog->slugRedirect(CatalogReader::SLUG_PRODUCT, $slug, $locale);
        if ($current !== null && $current !== $slug && $this->products->detail($current, $locale, $now) !== null) {
            return CatalogPage::moved($current);
        }
        $gone = $this->catalog->discontinuedProduct($current ?? $slug, $locale);

        return $gone === null ? CatalogPage::notFound() : CatalogPage::discontinued($gone);
    }

    public function category(string $slug, string $locale): CatalogPage
    {
        $category = $this->catalog->category($slug, $locale);
        if ($category !== null) {
            return CatalogPage::found($category);
        }
        $current = $this->catalog->slugRedirect(CatalogReader::SLUG_CATEGORY, $slug, $locale);

        return $current !== null && $current !== $slug && $this->catalog->category($current, $locale) !== null
            ? CatalogPage::moved($current)
            : CatalogPage::notFound();
    }

    public function brand(string $slug, string $locale): CatalogPage
    {
        $brand = $this->catalog->brand($slug);
        if ($brand !== null) {
            return CatalogPage::found($brand);
        }
        $current = $this->catalog->slugRedirect(CatalogReader::SLUG_BRAND, $slug, $locale);

        return $current !== null && $current !== $slug && $this->catalog->brand($current) !== null
            ? CatalogPage::moved($current)
            : CatalogPage::notFound();
    }
}
