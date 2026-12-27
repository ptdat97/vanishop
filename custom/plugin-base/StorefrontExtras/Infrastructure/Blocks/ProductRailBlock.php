<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\BlockLayout;
use Modules\Storefront\Contracts\PrefetchesProductCards;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\StorefrontExtras\Infrastructure\Bestsellers;
use Plugin\StorefrontExtras\Infrastructure\Links;
use Plugin\StorefrontExtras\Infrastructure\Products;
use Plugin\StorefrontExtras\Infrastructure\Tone;

/** Nhóm sản phẩm: một nguồn hàng, bố cục, tông nền, nhãn nhỏ và tối đa hai nút. Không có sản phẩm thì khối không hiện. */
final class ProductRailBlock implements PrefetchesProductCards, StorefrontBlock
{
    private const string BESTSELLERS = 'bestsellers';

    private const int DEFAULT_LIMIT = 12;

    public function __construct(
        private readonly Products $products,
        private readonly Bestsellers $bestsellers,
    ) {}

    public function type(): string
    {
        return 'extras_product_rail';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.product_rail_block.product_rail');
    }

    public function fields(): array
    {
        return [
            FieldDefinition::string('overline', 'vani-storefront-extras::texts.repeater.overline', max: 60),
            FieldDefinition::string('title', 'vani-storefront-extras::texts.repeater.title', max: 120),
            FieldDefinition::select('source', 'vani-storefront-extras::texts.repeater.source', [
                self::BESTSELLERS => 'vani-storefront-extras::texts.product_rail_block.best_sellers', ...Products::SOURCES,
            ], required: true),
            FieldDefinition::select('days', 'vani-storefront-extras::texts.product_rail_block.calculated_over', [
                '7' => 'vani-storefront-extras::texts.product_rail_block.text_7_days',
                '30' => 'vani-storefront-extras::texts.product_rail_block.text_30_days',
                '90' => 'vani-storefront-extras::texts.product_rail_block.text_90_days',
            ], help: 'vani-storefront-extras::texts.product_rail_block.calculated_over_help'),
            FieldDefinition::string('value', 'vani-storefront-extras::texts.repeater.source_value', max: 300),
            FieldDefinition::int('limit', 'vani-storefront-extras::texts.product_rail_block.number_products_1_24', help: 'vani-storefront-extras::texts.product_rail_block.default_12'),
            BlockLayout::field(),
            Tone::field(),
            Links::field(),
        ];
    }

    public function productIds(array $config, string $locale): array
    {
        [$source, $value, $limit] = self::source($config);

        return $source === self::BESTSELLERS
            ? $this->bestsellers->productIds($limit, $locale, self::days($config))
            : $this->products->ids($source, $value, $limit, $locale);
    }

    public function resolve(array $config, string $locale): array
    {
        [$source, $value, $limit] = self::source($config);

        return [
            'overline' => trim((string) ($config['overline'] ?? '')),
            'title' => trim((string) ($config['title'] ?? '')),
            'layout' => BlockLayout::of($config, BlockLayout::RAIL),
            'tone' => Tone::of($config),
            'links' => Links::of($config),
            'products' => $source === self::BESTSELLERS
                ? $this->bestsellers->cards($limit, $locale, self::days($config))
                : $this->products->from($source, $value, $limit, $locale),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{string, string, int} nguồn, giá trị của nguồn, số sản phẩm
     */
    private static function source(array $config): array
    {
        $source = (string) ($config['source'] ?? '');

        return [
            $source === self::BESTSELLERS || isset(Products::SOURCES[$source]) ? $source : 'newest',
            (string) ($config['value'] ?? ''),
            max(1, min(24, (int) ($config['limit'] ?? self::DEFAULT_LIMIT) ?: self::DEFAULT_LIMIT)),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function days(array $config): int
    {
        return in_array((string) ($config['days'] ?? ''), ['7', '30', '90'], true) ? (int) $config['days'] : Bestsellers::DAYS;
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.product-rail';
    }
}
