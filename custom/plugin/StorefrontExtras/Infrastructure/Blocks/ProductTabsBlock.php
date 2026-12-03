<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\NormalizesBlockConfiguration;
use Modules\Storefront\Contracts\PrefetchesProductCards;
use Plugin\StorefrontExtras\Infrastructure\Products;

/**
 * Sản phẩm theo tab (reference-parity §3.16-4): tối đa TABS tab, mỗi tab một nguồn (mới nhất, danh mục, bộ sưu tập,
 * thương hiệu, chọn tay). HTML xếp dọc các tab, JS chuyển thành tab. Tab không có sản phẩm bị bỏ.
 */
final class ProductTabsBlock implements NormalizesBlockConfiguration, PrefetchesProductCards
{
    public const int TABS = 4;

    public function __construct(private readonly Products $products) {}

    public function type(): string
    {
        return 'extras_product_tabs';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.product_tabs_block.products_tab');
    }

    public function fields(): array
    {
        $fields = [FieldDefinition::string('title', __('vani-storefront-extras::texts.product_tabs_block.title'), max: 120), FieldDefinition::int('limit', __('vani-storefront-extras::texts.product_tabs_block.products_per_tab_1_24'), help: __('vani-storefront-extras::texts.product_tabs_block.default_8'))];
        $fields[] = FieldDefinition::repeater('tabs', 'vani-storefront-extras::texts.repeater.tabs', [
            FieldDefinition::string('label', 'vani-storefront-extras::texts.repeater.title', max: 60),
            FieldDefinition::select('source', 'vani-storefront-extras::texts.repeater.source', Products::SOURCES),
            FieldDefinition::string('value', 'vani-storefront-extras::texts.repeater.source_value', max: 300),
        ], max: self::TABS);

        return $fields;
    }

    public function normalize(array $config): array
    {
        return RepeaterRows::normalize($config, 'tabs', 'tab', self::TABS, ['label', 'source', 'value']);
    }

    public function productIds(array $config, string $locale): array
    {
        $limit = max(1, min(24, (int) ($config['limit'] ?? 8) ?: 8));
        $ids = [];
        foreach ($this->tabs($config) as $row) {
            $ids = [...$ids, ...$this->products->ids((string) $row['source'], (string) ($row['value'] ?? ''), $limit, $locale)];
        }

        return $ids;
    }

    public function resolve(array $config, string $locale): array
    {
        $limit = max(1, min(24, (int) ($config['limit'] ?? 8) ?: 8));
        $tabs = [];
        foreach ($this->tabs($config) as $row) {
            $products = $this->products->from((string) $row['source'], (string) ($row['value'] ?? ''), $limit, $locale);
            if ($products !== []) {
                $tabs[] = ['label' => trim((string) $row['label']), 'products' => $products];
            }
        }

        return ['title' => (string) ($config['title'] ?? ''), 'tabs' => $tabs];
    }

    /**
     * Tab hợp lệ (có nhãn, nguồn đã biết).
     *
     * @param  array<string, mixed>  $config
     * @return list<array<string, mixed>>
     */
    private function tabs(array $config): array
    {
        return array_values(array_filter(
            (array) ($this->normalize($config)['tabs'] ?? []),
            fn (mixed $row): bool => is_array($row) && trim((string) ($row['label'] ?? '')) !== '' && isset(Products::SOURCES[(string) ($row['source'] ?? '')]),
        ));
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.product-tabs';
    }
}
