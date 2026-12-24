<?php

declare(strict_types=1);

namespace Modules\Storefront\View;

use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Shared\Contracts\RichText;
use Modules\Storefront\Application\Seo\SeoPresenter;

/**
 * Dữ liệu hiển thị của trang sản phẩm dựng sẵn cho theme (`$page` của `theme::pages.product`) từ chi tiết sản phẩm
 * (`ProductViews::detail`): theme chỉ in ra, không tự tính. Gồm metadata (tiêu đề, mô tả, JSON-LD — có giá trị dự phòng),
 * breadcrumb, gallery và trạng thái bộ chọn SKU mà Blade dùng trước khi Vue tiếp quản tương tác.
 * Plugin thêm dữ liệu cho sản phẩm qua `StorefrontEnricher` (resource `product`) và hiển thị tại slot của trang.
 */
final class ProductPage
{
    /** Bề rộng ảnh phóng to khi ảnh không có srcset. */
    private const int ZOOM_FALLBACK_WIDTH = 800;

    /** `sizes` của ảnh gallery theo bố cục 2 cột của PDP (khung 1152px). */
    private const string GALLERY_SIZES = '(min-width: 1152px) 560px, (min-width: 768px) 50vw, 100vw';

    public function __construct(
        private readonly MediaUrls $media,
        private readonly MediaDirectory $mediaDirectory,
    ) {}

    /**
     * @param  array<string, mixed>  $product
     * @return array{
     *     meta: array{title: string, description: string|null, image: string|null, json_ld: list<string>},
     *     description_html: string,
     *     care_html: string,
     *     crumbs: list<array{label: string, url?: string}>,
     *     gallery: array<string, mixed>,
     *     variant_state: array<string, mixed>,
     *     can_buy: bool,
     *     purchase_enabled: bool,
     *     not_in_market: bool
     * }
     */
    public function for(array $product, ?string $requestedSku = null): array
    {
        // "Giữ tỉ lệ gốc" → khung 3:4 mặc định của theme.
        [$ratioW, $ratioH] = $this->media->productRatio() ?? [3, 4];

        $state = VariantSelector::for($product, $requestedSku, self::priceHtml(...));
        $selected = $state['selected'];
        $canBuy = (bool) ($product['purchase']['is_purchasable'] ?? false);

        return [
            'meta' => SeoPresenter::productMeta($product),
            'description_html' => RichText::render((string) ($product['description_html'] ?? $product['description'] ?? '')),
            'care_html' => RichText::render((string) ($product['care_instructions_html'] ?? $product['care_instructions'] ?? '')),
            'crumbs' => SeoPresenter::productCrumbs($product),
            'gallery' => $this->gallery(
                $product,
                $ratioW,
                $ratioH,
                $state['initial_images'],
                $state['common_images'] === [] ? $this->media->image(null, self::ZOOM_FALLBACK_WIDTH, 'product') : null,
            ),
            'variant_state' => $state,
            'can_buy' => $canBuy,
            'purchase_enabled' => $canBuy && ($selected['purchasable'] ?? true),
            // SKU đang chọn, hoặc cả sản phẩm khi chưa chọn đủ — cùng quy tắc với `product-variant-island.js`.
            'not_in_market' => ($selected['availability'] ?? $product['inventory']['availability_status'] ?? null) === 'not_in_market',
        ];
    }

    /**
     * @param  array<string, mixed>  $product
     * @param  list<int>  $visible
     * @return array{aspect: string, label: string, slides: list<array<string, mixed>>, thumbs: list<array<string, mixed>>, navigation: bool, visible_count: int, placeholder: string|null}
     */
    private function gallery(array $product, int $ratioW, int $ratioH, array $visible, ?string $placeholder): array
    {
        $name = (string) $product['name'];
        $images = array_values((array) ($product['media']['gallery'] ?? []));
        $imageIds = array_column(array_filter($images, static fn (array $image): bool => ($image['kind'] ?? 'image') !== 'video'), 'id');
        $originals = $this->mediaDirectory->find($imageIds);
        $height = fn (int $width): int => (int) round($width * $ratioH / $ratioW);
        $first = $visible === [] ? null : min($visible);

        $slides = array_map(function (int $index, array $image) use ($name, $height, $first, $visible, $originals): array {
            $original = $originals[$image['id'] ?? 0] ?? null;
            if ($original?->width > 0 && $original->height > 0) {
                [$zoomUrl, $zoomWidth, $zoomHeight] = [$original->url, $original->width, $original->height];
            } else {
                [$zoomUrl, $zoomWidth] = self::largest($image);
                $zoomUrl = $original->url ?? $zoomUrl;
                $zoomHeight = $height($zoomWidth);
            }

            return [
                // Video Thư viện (L24): theme hiện <video controls poster>, không phóng to.
                'kind' => ($image['kind'] ?? 'image') === 'video' ? 'video' : 'image', 'poster' => $image['poster_url'] ?? null,
                'url' => (string) $image['url'], 'srcset' => $image['srcset'] ?? null, 'sizes' => ($image['srcset'] ?? null) ? self::GALLERY_SIZES : null,
                'alt' => (string) ($image['alt'] ?? $name), 'width' => 600, 'height' => $height(600),
                // Ảnh đầu là LCP: tải ngay, ưu tiên cao; ảnh sau tải lười.
                'main' => $index === $first, 'hidden' => ! in_array($index, $visible, true),
                'zoom' => ['url' => $zoomUrl, 'width' => $zoomWidth, 'height' => $zoomHeight],
                'zoom_label' => __('storefront::labels.product_image_zoom', ['index' => $index + 1, 'name' => $name]),
            ];
        }, array_keys($images), $images);

        $thumbs = count($images) > 1 ? array_map(fn (int $index, array $image): array => [
            'index' => $index, 'kind' => ($image['kind'] ?? 'image') === 'video' ? 'video' : 'image',
            'thumb_url' => ($image['kind'] ?? 'image') === 'video' ? ($image['thumb_url'] ?? null) : (string) ($image['thumb_url'] ?? $image['url']),
            'width' => 150, 'height' => $height(150), 'active' => $index === $first, 'hidden' => ! in_array($index, $visible, true),
            'label' => __('storefront::labels.product_image', ['index' => $index + 1, 'name' => $name]),
        ], array_keys($images), $images) : [];

        return [
            'aspect' => "{$ratioW} / {$ratioH}",
            'label' => __('storefront::labels.product_gallery', ['name' => $name]),
            'slides' => $slides,
            'thumbs' => $thumbs,
            'navigation' => count($slides) > 1,
            'visible_count' => count($visible),
            'placeholder' => $placeholder,
        ];
    }

    /**
     * Phóng to ảnh gallery chưa có metadata gốc: lấy bản lớn nhất trong srcset hoặc ảnh chính.
     *
     * @param  array<string, mixed>  $image
     * @return array{0: string, 1: int}
     */
    private static function largest(array $image): array
    {
        $best = [(string) $image['url'], self::ZOOM_FALLBACK_WIDTH];
        foreach (explode(',', (string) ($image['srcset'] ?? '')) as $entry) {
            [$source, $width] = array_pad(preg_split('/\s+/', trim($entry)) ?: [], 2, '');
            if ($source !== '' && (int) $width > $best[1]) {
                $best = [$source, (int) $width];
            }
        }

        return $best;
    }

    /** @param  array<string, mixed>  $variant */
    private static function priceHtml(array $variant): ?string
    {
        $price = $variant['price'] ?? null;

        return $price === null ? null : view('theme::partials.variant-price', ['price' => $price])->render();
    }
}
