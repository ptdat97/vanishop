<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Seo;

use Modules\Shared\Support\LocalizedUrls;

/**
 * SEO của trang sản phẩm/danh mục/thương hiệu/bộ sưu tập — một nguồn cho mọi kênh (0.5.166). Blade nhận các phần
 * (`$meta`, `$page['meta']`, `$crumbs` → partial breadcrumb); Storefront API trả gộp thành `seo` của
 * `GET /products/{slug}`, `/categories/{slug}`, `/brands/{slug}`, `/collections/{slug}`:
 * `{title, description, image, json_ld, breadcrumb}`. `json_ld` là các khối JSON-LD trang Blade in (sản phẩm: `Product`;
 * mọi trang: `BreadcrumbList`), chuỗi đã an toàn để in trong `<script type="application/ld+json">`. `breadcrumb` gồm
 * "Trang chủ" ở đầu, mục cuối là trang hiện tại (`url` null) — URL là URL storefront (`VANI_STOREFRONT_URL` khi headless).
 */
final class SeoPresenter
{
    public function __construct(private readonly Breadcrumbs $breadcrumbs) {}

    /**
     * Metadata trang sản phẩm (Blade `$page['meta']`). Ảnh: ảnh đầu gallery → ảnh đại diện.
     *
     * @param  array<string, mixed>  $product  ProductViews::detail
     * @return array{title: string, description: string|null, image: string|null, json_ld: list<string>}
     */
    public static function productMeta(array $product): array
    {
        $image = PageMeta::absoluteUrl($product['media']['gallery'][0]['url'] ?? $product['image_url'] ?? null);

        return [
            'title' => PageMeta::title($product['meta_title'] ?? null, (string) $product['name']),
            'description' => PageMeta::description($product['meta_description'] ?? null, $product['description'] ?? null),
            'image' => $image,
            'json_ld' => [StructuredData::product([
                ...$product, 'image_url' => $image,
                'url' => ($product['slug'] ?? null) === null ? null : LocalizedUrls::route('storefront.product', (string) $product['slug']),
            ])],
        ];
    }

    /**
     * @param  array<string, mixed>  $product
     * @return list<array{label: string, url?: string|null}>
     */
    public static function productCrumbs(array $product): array
    {
        return [...Breadcrumbs::categories((array) ($product['breadcrumb'] ?? [])), ['label' => (string) $product['name']]];
    }

    /**
     * @param  array<string, mixed>  $category  CatalogReader::category
     * @return list<array{label: string, url?: string|null}>
     */
    public static function categoryCrumbs(array $category): array
    {
        return Breadcrumbs::categories($category['breadcrumb'] ?? [['name' => $category['name'], 'slug' => $category['slug']]]);
    }

    /**
     * @param  array<string, mixed>  $brand  CatalogReader::brand
     * @return list<array{label: string, url?: string|null}>
     */
    public static function brandCrumbs(array $brand): array
    {
        return [['label' => __('storefront::labels.brands'), 'url' => LocalizedUrls::route('storefront.brands')], ['label' => (string) $brand['name']]];
    }

    /**
     * @param  array<string, mixed>  $collection  CollectionPages::published
     * @return list<array{label: string, url?: string|null}>
     */
    public static function collectionCrumbs(array $collection): array
    {
        return [['label' => __('storefront::labels.collections'), 'url' => LocalizedUrls::route('storefront.collections')], ['label' => (string) $collection['name']]];
    }

    /**
     * @param  array<string, mixed>  $category
     * @return array{title: string, description: string|null, image: string|null}
     */
    public static function categoryMeta(array $category): array
    {
        return PageMeta::for($category, $category['image_url'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $brand
     * @return array{title: string, description: string|null, image: string|null}
     */
    public static function brandMeta(array $brand): array
    {
        return PageMeta::for($brand, $brand['logo_url'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $collection
     * @return array{title: string, description: string|null, image: string|null}
     */
    public static function collectionMeta(array $collection): array
    {
        return PageMeta::for($collection, $collection['image_url'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    public function product(array $product): array
    {
        return $this->compose(self::productMeta($product), self::productCrumbs($product));
    }

    /**
     * @param  array<string, mixed>  $category
     * @return array<string, mixed>
     */
    public function category(array $category): array
    {
        return $this->compose(self::categoryMeta($category), self::categoryCrumbs($category));
    }

    /**
     * @param  array<string, mixed>  $brand
     * @return array<string, mixed>
     */
    public function brand(array $brand): array
    {
        return $this->compose(self::brandMeta($brand), self::brandCrumbs($brand));
    }

    /**
     * @param  array<string, mixed>  $collection
     * @return array<string, mixed>
     */
    public function collection(array $collection): array
    {
        return $this->compose(self::collectionMeta($collection), self::collectionCrumbs($collection));
    }

    /**
     * @param  array{title: string, description: string|null, image: string|null, json_ld?: list<string>}  $meta
     * @param  list<array{label: string, url?: string|null}>  $crumbs
     * @return array{title: string, description: string|null, image: string|null, json_ld: list<string>, breadcrumb: list<array{label: string, url: string|null}>}
     */
    private function compose(array $meta, array $crumbs): array
    {
        $trail = $this->breadcrumbs->trail($crumbs);

        return [
            'title' => $meta['title'],
            'description' => $meta['description'],
            'image' => $meta['image'],
            'json_ld' => [...($meta['json_ld'] ?? []), $trail['json_ld']],
            'breadcrumb' => array_map(fn (array $item): array => ['label' => $item['label'], 'url' => $item['url']], $trail['items']),
        ];
    }
}
