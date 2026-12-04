<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure;

use Modules\Catalog\Contracts\Data\ProductFilters;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Storefront\Contracts\ProductCards;

/**
 * Thẻ sản phẩm cho khối: theo nguồn (mới nhất / danh mục / bộ sưu tập / thương hiệu / chọn tay) — cùng dạng thẻ của Core.
 */
final class Products
{
    public const array SOURCES = ['newest' => 'vani-storefront-extras::texts.products.newest', 'category' => 'vani-storefront-extras::texts.products.category', 'collection' => 'vani-storefront-extras::texts.products.collections', 'brand' => 'vani-storefront-extras::texts.products.brand', 'ids' => 'vani-storefront-extras::texts.products.manual_pick_product_ids'];

    public function __construct(
        private readonly ProductCards $cards,
        private readonly MediaDirectory $media,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function from(string $source, string $value, int $limit, string $locale): array
    {
        $limit = max(1, min(24, $limit));
        if ($source === 'ids') {
            return $this->cards->forIds(self::pickedIds($value, $limit), $locale);
        }

        // Chỉ tìm id rồi dựng thẻ (Core 0.5.100) — không đếm tổng, không facet, không nạp sản phẩm hai lần.
        return $this->cards->forFilters(self::filters($source, $value, $limit), $locale);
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
        return $productIds === [] ? [] : $this->cards->forIds($productIds, $locale);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{string, string}>
     */
    public function images(array $rows, int $width): array
    {
        $mediaIds = array_values(array_unique(array_filter(array_map(
            fn (array $row): ?int => is_numeric($row['media'] ?? null) && (int) $row['media'] > 0 ? (int) $row['media'] : null,
            $rows,
        ))));
        $media = $mediaIds === [] ? [] : $this->media->find($mediaIds);
        $images = [];

        foreach ($rows as $row) {
            $mediaId = is_numeric($row['media'] ?? null) && (int) $row['media'] > 0 ? (int) $row['media'] : null;
            $image = $mediaId === null ? null : ($media[$mediaId] ?? null);
            $images[] = $image === null ? ['', ''] : [$image->urlFor($width), $image->srcset()];
        }

        return $images;
    }

    /** Link nội bộ (`/…`) hoặc http(s) — chặn `javascript:`… */
    public static function safeUrl(mixed $url): string
    {
        $url = trim((string) $url);

        return preg_match('#^(/(?!/)|https?://)#i', $url) === 1 ? $url : '';
    }

    /**
     * Ảnh của Thư viện ảnh theo id (chuỗi rỗng khi không có).
     */
    public static function image(mixed $mediaId, int $width): string
    {
        return is_numeric($mediaId) && (int) $mediaId > 0 ? vani_image((int) $mediaId, $width) : '';
    }
}
