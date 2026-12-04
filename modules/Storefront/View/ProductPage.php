<?php

declare(strict_types=1);

namespace Modules\Storefront\View;

use Modules\Catalog\Contracts\MediaUrls;

/**
 * Dữ liệu hiển thị của trang sản phẩm dựng sẵn cho theme (`$page` của `theme::pages.product`) từ chi tiết sản phẩm
 * (`ProductViews::detail`): theme chỉ in ra, không tự tính. Gồm metadata (tiêu đề, mô tả, JSON-LD — có giá trị dự phòng),
 * breadcrumb, gallery (khung theo tỉ lệ ảnh sản phẩm, ảnh phóng to = bản lớn nhất trong srcset), bộ chọn biến thể
 * ({@see VariantSelector}, kèm tên/giá trị ô nhập, giá từng SKU dạng HTML), CSS ẩn/hiện nhóm SKU theo trục đầu và dữ liệu
 * cho bộ chọn tương tác của theme (`variant_state`: mỗi trục một hàng, ảnh theo SKU).
 * Plugin thêm dữ liệu cho sản phẩm qua `StorefrontEnricher` (resource `product`) và hiển thị tại slot của trang.
 */
final class ProductPage
{
    /** Bề rộng ảnh phóng to khi ảnh không có srcset. */
    private const int ZOOM_FALLBACK_WIDTH = 800;

    /** `sizes` của ảnh gallery theo bố cục 2 cột của PDP (khung 1152px). */
    private const string GALLERY_SIZES = '(min-width: 1152px) 560px, (min-width: 768px) 50vw, 100vw';

    /** @var array<int, string|null> HTML giá theo id SKU — mỗi SKU render partial giá một lần cho cả bộ chọn lẫn `variant_state`. */
    private array $renderedPrices = [];

    public function __construct(private readonly MediaUrls $media) {}

    /**
     * @param  array<string, mixed>  $product
     * @return array{
     *     meta: array{title: string, description: string|null, image: string|null, json_ld: list<string>},
     *     crumbs: list<array{label: string, url?: string}>,
     *     gallery: array<string, mixed>,
     *     selector: array<string, mixed>,
     *     variant_css: string|null,
     *     variant_state: array<string, mixed>|null,
     *     can_buy: bool
     * }
     */
    public function for(array $product, ?string $requestedSku = null): array
    {
        $this->renderedPrices = [];
        // "Giữ tỉ lệ gốc" → khung 3:4 mặc định của theme (như `vani_product_ratio()`).
        [$ratioW, $ratioH] = $this->media->productRatio() ?? [3, 4];

        return [
            'meta' => self::meta($product),
            'crumbs' => [...Breadcrumbs::categories((array) ($product['breadcrumb'] ?? [])), ['label' => (string) $product['name']]],
            'gallery' => self::gallery($product, $ratioW, $ratioH),
            'selector' => $selector = $this->selector($product, $requestedSku),
            'variant_css' => self::variantCss($selector),
            'variant_state' => $this->variantState($product),
            'can_buy' => (bool) ($product['purchase']['is_purchasable'] ?? false),
        ];
    }

    /**
     * Tiêu đề: `meta_title` → tên. Mô tả: `meta_description` → đoạn đầu mô tả (≤ 160 ký tự) → null.
     *
     * @param  array<string, mixed>  $product
     * @return array{title: string, description: string|null, image: string|null, json_ld: list<string>}
     */
    private static function meta(array $product): array
    {
        $image = PageMeta::absoluteUrl($product['media']['gallery'][0]['url'] ?? $product['image_url'] ?? null);

        return [
            'title' => PageMeta::title($product['meta_title'] ?? null, (string) $product['name']),
            'description' => PageMeta::description($product['meta_description'] ?? null, $product['description'] ?? null),
            'image' => $image,
            'json_ld' => [StructuredData::product([...$product, 'image_url' => $image])],
        ];
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array{aspect: string, label: string, slides: list<array<string, mixed>>, thumbs: list<array<string, mixed>>, navigation: bool}
     */
    private static function gallery(array $product, int $ratioW, int $ratioH): array
    {
        $name = (string) $product['name'];
        $images = array_values((array) ($product['media']['gallery'] ?? []));
        $fallback = $product['image_url'] ?? null;
        $sources = $images !== [] ? $images : ($fallback !== null ? [['url' => $fallback, 'srcset' => null, 'alt' => $name]] : []);
        $height = fn (int $width): int => (int) round($width * $ratioH / $ratioW);

        $slides = array_map(function (int $index, array $image) use ($name, $height): array {
            [$zoomUrl, $zoomWidth] = self::largest($image);

            return [
                // Video Thư viện (L24): theme hiện <video controls poster>, không phóng to.
                'kind' => ($image['kind'] ?? 'image') === 'video' ? 'video' : 'image', 'poster' => $image['poster_url'] ?? null,
                'url' => (string) $image['url'], 'srcset' => $image['srcset'] ?? null, 'sizes' => ($image['srcset'] ?? null) ? self::GALLERY_SIZES : null,
                'alt' => (string) ($image['alt'] ?? $name), 'width' => 600, 'height' => $height(600),
                // Ảnh đầu là LCP: tải ngay, ưu tiên cao; ảnh sau tải lười.
                'main' => $index === 0,
                'zoom' => ['url' => $zoomUrl, 'width' => $zoomWidth, 'height' => $height($zoomWidth)],
                'zoom_label' => __('storefront::labels.product_image_zoom', ['index' => $index + 1, 'name' => $name]),
            ];
        }, array_keys($sources), $sources);

        $thumbs = count($images) > 1 ? array_map(fn (int $index, array $image): array => [
            'index' => $index, 'url' => (string) $image['url'], 'kind' => ($image['kind'] ?? 'image') === 'video' ? 'video' : 'image',
            'thumb_url' => ($image['kind'] ?? 'image') === 'video' ? ($image['thumb_url'] ?? null) : (string) ($image['thumb_url'] ?? $image['url']),
            'width' => 150, 'height' => $height(150), 'active' => $index === 0,
            'label' => __('storefront::labels.product_image', ['index' => $index + 1, 'name' => $name]),
        ], array_keys($images), $images) : [];

        return [
            'aspect' => "{$ratioW} / {$ratioH}",
            'label' => __('storefront::labels.product_gallery', ['name' => $name]),
            'slides' => $slides,
            'thumbs' => $thumbs,
            'navigation' => count($slides) > 1,
        ];
    }

    /**
     * Bản lớn nhất trong srcset ("url 480w, url 960w") — ảnh phóng to; không có srcset → ảnh chính, rộng mặc định.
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

    /**
     * Bộ chọn của {@see VariantSelector} kèm những gì theme cần in: tên/giá trị ô nhập của trục đầu, SKU bị khoá, giá từng
     * SKU dạng HTML (partial `theme::partials.variant-price`, JS thay vào chỗ giá) và câu nhắc khi chưa chọn.
     *
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    private function selector(array $product, ?string $requestedSku): array
    {
        $selector = VariantSelector::for($product, $requestedSku);
        $selector['choose_message'] = $selector['rest_names'] !== []
            ? __('storefront::messages.choose_option', ['name' => implode(', ', $selector['rest_names'])])
            : __('storefront::messages.choose_variant');
        $selector['rest_label'] = implode(' / ', $selector['rest_names']);
        $withPrice = fn (array $variant): array => [...$variant, 'price_html' => $this->priceHtml($variant)];

        $primary = $selector['primary'];
        if ($primary !== null) {
            $single = $primary['single'];
            $primary['input_name'] = $single ? 'variant_id' : "axis[{$primary['code']}]";
            $primary['values'] = array_map(function (array $value) use ($single, $withPrice): array {
                if ($single) {
                    $value['variant'] = $withPrice($value['variant']);
                }
                $disabled = $single && $value['variant']['disabled'];

                return [
                    ...$value,
                    'input_value' => $single ? (string) $value['variant']['id'] : (string) $value['code'],
                    'disabled' => $disabled,
                    'checked' => $value['checked'] && ! $disabled,
                    'images' => $single ? $value['variant']['images'] : $value['images'],
                    'price_html' => $single ? $value['variant']['price_html'] : null,
                    'low_stock' => $single && $value['variant']['availability'] === 'low_stock',
                ];
            }, $primary['values']);
            $selector['primary'] = $primary;
        }
        $selector['groups'] = array_map(fn (array $variants): array => array_map(fn (array $variant): array => [
            ...$withPrice($variant), 'checked' => $variant['checked'] && ! $variant['disabled'],
        ], $variants), $selector['groups']);

        return $selector;
    }

    /**
     * Dữ liệu cho bộ chọn tương tác của theme (JS tự tính tổ hợp theo từng trục): các trục với giá trị có SKU đang bán, mọi
     * SKU đang bán kèm giá trị từng trục, trạng thái hàng, mua được không (như SKU không bị khoá ở {@see VariantSelector}),
     * giá dạng HTML và vị trí ảnh của SKU trong gallery (chỉ số slide). Sản phẩm không có trục → null.
     *
     * @param  array<string, mixed>  $product
     * @return array{
     *     options: list<array{code: string, name: string, display_type: string, values: list<array{id: int, code: string, name: string, hex: string|null, image_url: string|null}>}>,
     *     variants: list<array{id: int, sku: string, values: array<string, int>, availability: string|null, purchasable: bool, price_html: string|null, images: list<int>}>
     * }|null
     */
    private function variantState(array $product): ?array
    {
        $options = array_values((array) ($product['options'] ?? []));
        if ($options === []) {
            return null;
        }
        $slides = array_flip(array_map(fn (array $image): int => (int) ($image['id'] ?? 0), array_values((array) ($product['media']['gallery'] ?? []))));
        $hidePrice = ! empty($product['price_hidden']);

        $variants = [];
        foreach ((array) ($product['variants'] ?? []) as $variant) {
            if (! $variant['is_active']) {
                continue;
            }
            $values = [];
            foreach ($variant['option_values'] as $optionValue) {
                $values[(string) $optionValue['option']] = (int) $optionValue['value_id'];
            }
            $images = array_map(fn (mixed $id): ?int => $slides[(int) $id] ?? null, (array) ($variant['media']['image_ids'] ?? []));
            $variants[] = [
                'id' => (int) $variant['id'], 'sku' => (string) $variant['sku'], 'values' => $values,
                'availability' => $variant['availability'],
                'purchasable' => $variant['availability'] !== 'out_of_stock' && ($variant['price'] !== null || $hidePrice),
                'price_html' => $this->priceHtml($variant),
                'images' => array_values(array_unique(array_filter($images, fn (?int $index): bool => $index !== null))),
            ];
        }

        $used = [];
        foreach ($variants as $variant) {
            foreach ($variant['values'] as $code => $valueId) {
                $used["{$code}:{$valueId}"] = true;
            }
        }

        return [
            'options' => array_map(fn (array $option): array => [
                'code' => (string) $option['code'], 'name' => (string) ($option['name'] ?? $option['code']), 'display_type' => (string) ($option['display_type'] ?? 'button'),
                'values' => array_values(array_map(fn (array $value): array => [
                    'id' => (int) $value['id'], 'code' => (string) $value['code'], 'name' => (string) ($value['name'] ?? $value['code']),
                    'hex' => $value['hex'] ?? null, 'image_url' => $value['image_url'] ?? null,
                ], array_filter($option['values'], fn (array $value): bool => isset($used["{$option['code']}:{$value['id']}"])))),
            ], $options),
            'variants' => $variants,
        ];
    }

    /**
     * Giá của một SKU dạng HTML (partial `theme::partials.variant-price`); không có giá → null.
     *
     * @param  array<string, mixed>  $variant
     */
    private function priceHtml(array $variant): ?string
    {
        if (! $variant['price']) {
            return null;
        }

        return $this->renderedPrices[(int) $variant['id']] ??= view('theme::partials.variant-price', ['price' => $variant['price']])->render();
    }

    /**
     * Chỉ nhóm SKU / nhãn của giá trị trục đầu đang chọn hiện ra — CSS `:has()`, không cần JS. Giá trị nằm trong chuỗi
     * CSS đã thoát (mọi ký tự ngoài chữ/số thành `\HEX `), in thô trong `<style>` được.
     *
     * @param  array<string, mixed>  $selector
     */
    private static function variantCss(array $selector): ?string
    {
        $primary = $selector['primary'];
        if ($primary === null || $primary['values'] === []) {
            return null;
        }
        $css = '[data-variant-form] [data-option-group], [data-variant-form] [data-option-label] { display: none; }';
        foreach ($primary['values'] as $value) {
            $code = self::cssString((string) $value['code']);
            $checked = "[data-variant-form]:has([data-primary][data-option-value={$code}]:checked)";
            $css .= "\n{$checked} [data-option-group={$code}] { display: block; }\n{$checked} [data-option-label={$code}] { display: inline; }";
        }

        return $css;
    }

    private static function cssString(string $value): string
    {
        return '"'.preg_replace_callback('/[^A-Za-z0-9_-]/u', fn (array $match): string => '\\'.dechex((int) mb_ord($match[0])).' ', $value).'"';
    }
}
