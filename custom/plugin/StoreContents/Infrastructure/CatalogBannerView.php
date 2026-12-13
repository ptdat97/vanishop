<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Infrastructure;

use Modules\Storefront\Contracts\Data\SlotView;

/**
 * Banner đầu trang (có h1) thay phần đầu mặc định của theme: trang tất cả danh mục (slot `categories.header`) và trang
 * danh mục / thương hiệu / bộ sưu tập (slot `plp.header`). Một view `catalog-banner` cho mọi trang.
 */
final class CatalogBannerView
{
    public const string VIEW = 'vani-store-contents::catalog-banner';

    public const array LISTING_TYPES = ['category', 'brand', 'collection'];

    /**
     * Trang tất cả danh mục: dòng chữ nhỏ, tiêu đề, giới thiệu, link xuống danh sách danh mục.
     */
    public static function categories(): SlotView
    {
        return self::view([
            'titleId' => 'categories-title',
            'markers' => ['listing-banner', 'categories-banner'],
            'eyebrow' => __('vani-store-contents::storefront.explore_categories'),
            'heading' => __('vani-store-contents::storefront.categories_heading'),
            'intro' => __('vani-store-contents::storefront.categories_intro'),
            'actionUrl' => '#category-list',
            'actionLabel' => __('vani-store-contents::storefront.browse_categories'),
        ]);
    }

    /**
     * Trang danh mục / thương hiệu / bộ sưu tập: tên, mô tả, ảnh (logo với thương hiệu).
     *
     * @param  'category'|'brand'|'collection'  $type
     * @param  array<string, mixed>  $page  danh mục / thương hiệu / bộ sưu tập của trang (có `name`)
     */
    public static function listing(string $type, array $page): SlotView
    {
        return self::view([
            'titleId' => 'listing-title',
            'markers' => ['listing-banner', $type.'-banner'],
            'logoUrl' => $page['logo_url'] ?? null,
            'logoSrcset' => $page['logo_srcset'] ?? null,
            'logoAlt' => $page['name'],
            'heading' => $page['name'],
            'intro' => $page['description'] ?? null,
            'introHtml' => $page['description_html'] ?? null,
            'bannerImage' => $page['image_url'] ?? null,
            'bannerImageSrcset' => $page['image_srcset'] ?? null,
            'responsiveImage' => $page['responsive_image'] ?? null,
            'actionUrl' => '#listing-products',
            'actionLabel' => __('vani-store-contents::storefront.browse_products'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function view(array $data): SlotView
    {
        return new SlotView(self::VIEW, [
            'eyebrow' => null,
            'logoUrl' => null,
            'logoSrcset' => null,
            'logoAlt' => null,
            'intro' => null,
            'introHtml' => null,
            'bannerImage' => null,
            'bannerImageSrcset' => null,
            'responsiveImage' => null,
            ...$data,
        ]);
    }
}
