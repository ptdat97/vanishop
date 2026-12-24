<?php

declare(strict_types=1);

namespace Modules\Storefront\View;

use Closure;
use Modules\Storefront\Application\ProductViews;

/** Trạng thái ban đầu của bộ chọn, dựng từ cùng dữ liệu chi tiết sản phẩm với Storefront API. */
final class VariantSelector
{
    /**
     * @param  array<string, mixed>  $product
     * @param  Closure(array<string, mixed>): ?string  $priceHtml
     * @return array<string, mixed>
     */
    public static function for(array $product, ?string $requestedSku, Closure $priceHtml): array
    {
        $slides = array_flip(array_column($product['media']['gallery'] ?? [], 'id'));
        $imageIndexes = static fn (array $ids): array => array_values(array_unique(array_filter(array_map(static fn (int $id): ?int => $slides[$id] ?? null, $ids), static fn (?int $index): bool => $index !== null)));
        $commonImages = $imageIndexes($product['media']['common_image_ids'] ?? []);
        $hidden = (bool) ($product['price_hidden'] ?? false);
        $axes = $product['options'] ?? [];
        $variants = [];
        $requested = null;
        $default = null;

        foreach ($product['variants'] ?? [] as $source) {
            if (! $source['is_active']) {
                continue;
            }
            $variant = [
                'id' => (int) $source['id'],
                'sku' => (string) $source['sku'],
                'values' => array_column($source['option_values'] ?? [], 'value_id', 'option'),
                'availability' => $source['availability'] ?? null,
                'purchasable' => ProductViews::variantPurchasable($source, $hidden),
                'price_html' => $priceHtml($source),
                'images' => $imageIndexes($source['media']['image_ids'] ?? []),
            ];
            // SKU không có ảnh riêng nhận ảnh chung (`image_ids` = ảnh chung) — không góp vào ảnh của lựa chọn dở.
            $variant['own_images'] = $variant['images'] !== [] && array_map('intval', $source['media']['image_ids'] ?? []) !== array_map('intval', $product['media']['common_image_ids'] ?? []);
            $variants[] = $variant;
            if ($requestedSku !== null && strcasecmp($variant['sku'], $requestedSku) === 0) {
                $requested = $variant;
            }
            if ($source['is_default'] ?? false) {
                $default = $variant;
            }
        }

        $default ??= $variants[0] ?? null;
        // Link SKU chỉ định đầy đủ tổ hợp; sản phẩm không có trục mua trực tiếp theo SKU mặc định.
        $selected = $requested ?? ($axes === [] ? $default : null);
        $selection = $selected['values'] ?? (count($axes) > 1 ? array_slice($default['values'] ?? [], 0, 1, preserve_keys: true) : []);
        $options = [];
        foreach ($axes as $axis) {
            $code = $axis['code'];
            $values = [];
            foreach ($axis['values'] as $value) {
                $status = self::valueStatus($variants, $selection, $code, $value['id']);
                if ($status !== null) {
                    $values[] = [...$value, 'status' => $status, 'selected' => ($selection[$code] ?? null) === $value['id']];
                }
            }
            if ($values === []) {
                continue;
            }
            $options[] = [...$axis, 'values' => $values, 'missing' => ! isset($selection[$code])];
        }

        return [
            'options' => $options,
            'variants' => $variants,
            'selected' => $selected,
            'common_images' => $commonImages,
            'initial_images' => $requested['images'] ?? ($axes === [] ? $commonImages : self::imagesFor($variants, $selection, $commonImages)),
            'client_options' => array_map(fn (array $axis): array => [
                'code' => $axis['code'], 'name' => $axis['name'], 'display_type' => $axis['display_type'],
                'values' => array_map(fn (array $value): array => array_intersect_key($value, array_fill_keys(['id', 'code', 'name'], true)), $axis['values']),
            ], $options),
        ];
    }

    /**
     * Ảnh của lựa chọn dở (chưa đủ trục) — cùng quy tắc với `product-variant-island.js`: ảnh riêng của mọi SKU khớp lựa chọn,
     * theo thứ tự SKU, không trùng; không SKU khớp nào có ảnh riêng, hoặc lựa chọn không thu hẹp được ảnh (bằng ảnh riêng của
     * mọi SKU, vd. mới chọn size) → ảnh chung. Đủ trục thì dùng ảnh của SKU (`images`).
     *
     * @param  list<array<string, mixed>>  $variants
     * @param  array<string, int>  $selection
     * @param  list<int>  $commonImages
     * @return list<int>
     */
    public static function imagesFor(array $variants, array $selection, array $commonImages): array
    {
        if ($selection === []) {
            return $commonImages;
        }
        $union = static fn (array $list): array => array_values(array_unique(array_merge([], ...array_map(
            static fn (array $variant): array => $variant['own_images'] ? $variant['images'] : [],
            $list,
        ))));
        $picked = $union(array_filter($variants, static fn (array $variant): bool => array_diff_assoc($selection, $variant['values']) === []));

        return $picked === [] || count($picked) === count($union($variants)) ? $commonImages : $picked;
    }

    /**
     * @param  list<array<string, mixed>>  $variants
     * @param  array<string, mixed>  $selection
     */
    private static function valueStatus(array $variants, array $selection, string $code, int $id): ?string
    {
        $status = null;
        $other = array_diff_key($selection, [$code => true]);
        foreach ($variants as $variant) {
            if (($variant['values'][$code] ?? null) !== $id) {
                continue;
            }
            $status ??= 'unavailable';
            if (array_diff_assoc($other, $variant['values']) !== []) {
                continue;
            }
            if ($variant['purchasable']) {
                return 'available';
            }
            // Chưa bán ở thị trường đang xem thì không phải hết hàng: giữ `unavailable`.
            if (($variant['availability'] ?? null) !== 'not_in_market') {
                $status = 'sold_out';
            }
        }

        return $status;
    }
}
