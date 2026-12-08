<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure;

use Modules\Catalog\Contracts\Data\ProductFilters;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Storefront\Contracts\ProductCards;

/**
 * Thẻ sản phẩm cho khối: theo nguồn (mới nhất / danh mục / bộ sưu tập / thương hiệu / chọn tay) — cùng dạng thẻ của Core.
 */
final class Products
{
    public const array SOURCES = ['newest' => 'vani-storefront-extras::texts.products.newest', 'category' => 'vani-storefront-extras::texts.products.category', 'collection' => 'vani-storefront-extras::texts.products.collections', 'brand' => 'vani-storefront-extras::texts.products.brand', 'ids' => 'vani-storefront-extras::texts.products.manual_pick_product_ids'];

    public function __construct(
        private readonly ProductCards $cards,
        private readonly MediaUrls $media,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function from(string $source, string $value, int $limit, string $locale): array
    {
        $limit = max(1, min(24, $limit));
        if ($source === 'ids') {
            return $this->byIds(self::pickedIds($value, $limit), $locale);
        }

        // Chỉ tìm id rồi dựng thẻ (Core 0.5.100) — không đếm tổng, không facet, không nạp sản phẩm hai lần.
        return $this->withResizedImages($this->cards->forFilters(self::filters($source, $value, $limit), $locale));
    }

    /**
     * Id sản phẩm {@see self::from()} sẽ hiện — khai báo trước để Core dựng thẻ của cả trang một lần (Core 0.5.125).
     *
     * @return list<int>
     */
    public function ids(string $source, string $value, int $limit, string $locale): array
    {
        $limit = max(1, min(24, $limit));

        return $source === 'ids' ? self::pickedIds($value, $limit) : $this->cards->productIds(self::filters($source, $value, $limit), $locale);
    }

    /**
     * @return list<int>
     */
    private static function pickedIds(string $value, int $limit): array
    {
        $ids = array_values(array_filter(array_map('intval', preg_split('/[\s,]+/', $value) ?: []), fn (int $id): bool => $id > 0));

        return array_slice($ids, 0, $limit);
    }

    private static function filters(string $source, string $value, int $limit): ProductFilters
    {
        $value = trim($value);

        return new ProductFilters(
            now: now()->getTimestamp(),
            categorySlug: $source === 'category' && $value !== '' ? $value : null,
            collectionSlug: $source === 'collection' && $value !== '' ? $value : null,
            perPage: $limit,
            brandSlugs: $source === 'brand' && $value !== '' ? [$value] : [],
        );
    }

    /**
     * @param  list<int>  $productIds
     * @return list<array<string, mixed>>
     */
    public function byIds(array $productIds, string $locale): array
    {
        return $productIds === [] ? [] : $this->withResizedImages($this->cards->forIds($productIds, $locale));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $presets
     * @return list<array{string, string}>
     */
    public function images(array $rows, array $presets): array
    {
        $ids = array_map(fn (array $row): int => (int) ($row['media'] ?? 0), $rows);
        $images = $this->media->resized(array_filter($ids), $presets);

        return array_map(fn (int $key): array => [$images[$key]['url'] ?? '', $images[$key]['srcset'] ?? ''], array_keys($rows));
    }

    private function withResizedImages(array $cards): array
    {
        $urls = [];
        foreach ($cards as $index => $card) {
            $urls["{$index}:cover"] = $card['image_url'] ?? '';
            $urls["{$index}:hover"] = $card['hover_image']['url'] ?? '';
            foreach ($card['colors'] ?? [] as $color => $swatch) {
                $urls["{$index}:color:{$color}"] = $swatch['image_url'] ?? '';
            }
        }
        $images = $this->media->resized(array_filter($urls), ExtrasImageSizes::CARD);

        foreach ($cards as $index => $card) {
            $cards[$index]['image_url'] = $images["{$index}:cover"]['url'] ?? null;
            $cards[$index]['image_srcset'] = $images["{$index}:cover"]['srcset'] ?? null;
            if (isset($images["{$index}:hover"])) {
                $hover = $images["{$index}:hover"];
                $cards[$index]['hover_image'] = ['url' => $hover['url'], 'srcset' => $hover['srcset']];
            } else {
                unset($cards[$index]['hover_image']);
            }
            foreach ($card['colors'] ?? [] as $color => $swatch) {
                $cards[$index]['colors'][$color]['image_url'] = $images["{$index}:color:{$color}"]['url'] ?? null;
            }
        }

        return $cards;
    }

    /** Link nội bộ (`/…`) hoặc http(s) — chặn `javascript:`… */
    public static function safeUrl(mixed $url): string
    {
        $url = trim((string) $url);

        return preg_match('#^(/(?!/)|https?://)#i', $url) === 1 ? $url : '';
    }
}
