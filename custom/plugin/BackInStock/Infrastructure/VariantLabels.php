<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Infrastructure;

/**
 * Nhãn size/màu ("Đỏ / M") từ dữ liệu sản phẩm (CatalogReader::productDetail, slot trang sản phẩm), đúng ngôn ngữ của dữ liệu đó.
 */
final class VariantLabels
{
    /**
     * @param  array<string, mixed>  $product
     * @return array<int, string> variant id => nhãn; sản phẩm một SKU → chuỗi rỗng
     */
    public static function of(array $product): array
    {
        $names = [];
        foreach ((array) ($product['options'] ?? []) as $option) {
            foreach ($option['values'] as $value) {
                $names[$option['code'].':'.$value['id']] = (string) $value['name'];
            }
        }
        $labels = [];
        foreach ((array) ($product['variants'] ?? []) as $variant) {
            $labels[(int) $variant['id']] = implode(' / ', array_filter(array_map(
                fn (array $value): string => $names[$value['option'].':'.$value['value_id']] ?? '',
                $variant['option_values'],
            ), fn (string $name): bool => $name !== ''));
        }

        return $labels;
    }
}
