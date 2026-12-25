<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\PrefetchesProductCards;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\StorefrontExtras\Infrastructure\Bestsellers;
use Plugin\StorefrontExtras\Infrastructure\Links;
use Plugin\StorefrontExtras\Infrastructure\Products;
use Plugin\StorefrontExtras\Infrastructure\Tone;

/** Dải sản phẩm trượt ngang: một nguồn hàng, tông nền, nhãn nhỏ và tối đa hai nút. Không có sản phẩm thì khối không hiện. */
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
                self::BESTSELLERS => 'vani-storefront-extras::texts.bestsellers_block.best_sellers', ...Products::SOURCES,
            ], required: true),
            FieldDefinition::string('value', 'vani-storefront-extras::texts.repeater.source_value', max: 300),
            FieldDefinition::int('limit', 'vani-storefront-extras::texts.bestsellers_block.number_products_1_24', help: 'vani-storefront-extras::texts.product_rail_block.default_12'),
            Tone::field(),
            Links::field(),
        ];
    }

    public function productIds(array $config, string $locale): array
    {
        [$source, $value, $limit] = self::source($config);

        return $source === self::BESTSELLERS
            ? $this->bestsellers->productIds($limit, $locale)
            : $this->products->ids($source, $value, $limit, $locale);
    }

    public function resolve(array $config, string $locale): array
    {
        [$source, $value, $limit] = self::source($config);

        return [
            'overline' => trim((string) ($config['overline'] ?? '')),
            'title' => trim((string) ($config['title'] ?? '')),
            'tone' => Tone::of($config),
            'links' => Links::of($config),
            'products' => $source === self::BESTSELLERS
                ? $this->bestsellers->cards($limit, $locale)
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

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.product-rail';
    }
}
