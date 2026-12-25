<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Seo;

use Modules\Extension\Facades\Hook;
use Modules\Shared\Domain\Money\Currency;

/**
 * schema.org JSON-LD cho trang storefront (SEO — storefront §5). Trả chuỗi JSON an toàn để in trong <script>.
 */
final class StructuredData
{
    /** Khoá do Core dựng (có thể vắng khi thiếu dữ liệu, vd. `offers` khi chưa có giá): plugin không đặt được. */
    private const array PRODUCT_KEYS = ['@context', '@type', 'name', 'sku', 'image', 'description', 'brand', 'url', 'offers'];

    /**
     * Plugin thêm khoá mới (vd. `aggregateRating`) qua filter `vani.storefront.structured_data.product`; khoá của Core
     * luôn giữ giá trị Core dựng.
     *
     * @param  array<string, mixed>  $product  ProductViews::detail
     */
    public static function product(array $product): string
    {
        $data = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product['name'],
            'sku' => $product['product_code'],
            'image' => $product['image_url'],
            'description' => $product['description'],
            'brand' => $product['brand'] === null ? null : ['@type' => 'Brand', 'name' => $product['brand']['name']],
            'url' => $product['url'] ?? null,
            'offers' => $product['price'] === null ? null : self::offer($product),
        ], fn (mixed $value): bool => $value !== null);
        $filtered = Hook::filter('vani.storefront.structured_data.product', $data, $product);
        $added = is_array($filtered) ? array_diff_key($filtered, array_flip(self::PRODUCT_KEYS)) : [];

        return self::encode([...$data, ...array_filter($added, fn (mixed $value, int|string $key): bool => is_string($key) && $value !== null, ARRAY_FILTER_USE_BOTH)]);
    }

    /**
     * Mọi SKU cùng giá → `Offer` một giá (kết quả mua sắm của công cụ tìm kiếm chỉ nhận dạng này); khác giá → `AggregateOffer`.
     *
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    private static function offer(array $product): array
    {
        ['min' => $min, 'max' => $max] = $product['price'];

        return array_filter([
            ...($min['amount'] === $max['amount']
                ? ['@type' => 'Offer', 'price' => self::decimal($min)]
                : ['@type' => 'AggregateOffer', 'lowPrice' => self::decimal($min), 'highPrice' => self::decimal($max)]),
            'priceCurrency' => $min['currency'],
            'availability' => $product['in_stock'] ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            'url' => $product['url'] ?? null,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * Schema.org nhận số ở đơn vị chính: 1999 cent → "19.99"; tiền không có phần lẻ giữ số nguyên.
     *
     * @param  array{amount: int, currency: string}  $money
     */
    private static function decimal(array $money): int|string
    {
        $exponent = Currency::of($money['currency'])->exponent;

        return $exponent === 0 ? $money['amount'] : number_format($money['amount'] / 10 ** $exponent, $exponent, '.', '');
    }

    /**
     * `BreadcrumbList` (0.3.66): mục không có URL (trang hiện tại) bỏ `item` như schema.org cho phép.
     *
     * @param  list<array{label: string, url: string|null}>  $crumbs
     */
    public static function breadcrumbs(array $crumbs): string
    {
        return self::encode([
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (int $index, array $crumb): array => array_filter([
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $crumb['label'],
                'item' => $crumb['url'],
            ], fn (mixed $value): bool => $value !== null), array_keys($crumbs), $crumbs),
        ]);
    }

    /**
     * Trang chủ (0.5.25): `Organization` (tên, logo = ảnh chia sẻ, SĐT, mạng xã hội) + `WebSite` có `SearchAction` (ô tìm
     * kiếm trên trang kết quả), chung một `@graph`.
     *
     * @param  list<string>  $sameAs  link mạng xã hội của cửa hàng
     */
    public static function store(string $name, string $url, string $searchUrl, ?string $logo, ?string $phone, array $sameAs): string
    {
        return self::encode([
            '@context' => 'https://schema.org',
            '@graph' => [
                array_filter([
                    '@type' => 'Organization',
                    '@id' => "{$url}#organization",
                    'name' => $name,
                    'url' => $url,
                    'logo' => $logo,
                    'contactPoint' => $phone === null ? null : ['@type' => 'ContactPoint', 'telephone' => $phone, 'contactType' => 'customer service'],
                    'sameAs' => $sameAs === [] ? null : $sameAs,
                ], fn (mixed $value): bool => $value !== null),
                [
                    '@type' => 'WebSite',
                    'name' => $name,
                    'url' => $url,
                    'publisher' => ['@id' => "{$url}#organization"],
                    'potentialAction' => [
                        '@type' => 'SearchAction',
                        'target' => ['@type' => 'EntryPoint', 'urlTemplate' => "{$searchUrl}?q={search_term_string}"],
                        'query-input' => 'required name=search_term_string',
                    ],
                ],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function encode(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }
}
