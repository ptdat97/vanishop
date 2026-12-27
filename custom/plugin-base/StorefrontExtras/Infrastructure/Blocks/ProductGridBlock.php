<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\BlockLayout;
use Modules\Storefront\Contracts\PrefetchesProductCards;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\StorefrontExtras\Infrastructure\Products;

/** Lưới sản phẩm giữ type cũ để dữ liệu Builder đã lưu tiếp tục render. */
final class ProductGridBlock implements PrefetchesProductCards, StorefrontBlock
{
    private const int DEFAULT_LIMIT = 8;

    public function __construct(private readonly Products $products) {}

    public function type(): string
    {
        return 'product_grid';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.product_grid_block.product_grid');
    }

    public function fields(): array
    {
        return [
            FieldDefinition::string('title', 'vani-storefront-extras::texts.product_grid_block.title', max: 120),
            FieldDefinition::select('source', 'vani-storefront-extras::texts.repeater.source', Products::SOURCES, required: true),
            FieldDefinition::string('slug', 'vani-storefront-extras::texts.repeater.source_value', max: 300),
            FieldDefinition::int('limit', 'vani-storefront-extras::texts.product_grid_block.number_products_1_24'),
            BlockLayout::field(),
        ];
    }

    public function productIds(array $config, string $locale): array
    {
        [$source, $slug, $limit] = self::selection($config);

        return $this->products->ids($source, $slug, $limit, $locale);
    }

    public function resolve(array $config, string $locale): array
    {
        [$source, $slug, $limit] = self::selection($config);
        $title = trim((string) ($config['title'] ?? ''));

        return [
            'title' => $title,
            'layout' => BlockLayout::of($config, BlockLayout::GRID),
            'products' => $this->products->from($source, $slug, $limit, $locale),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{string, string, int}
     */
    private static function selection(array $config): array
    {
        $source = (string) ($config['source'] ?? 'newest');

        return [
            isset(Products::SOURCES[$source]) ? $source : 'newest',
            trim((string) ($config['slug'] ?? '')),
            max(1, min(24, (int) ($config['limit'] ?? self::DEFAULT_LIMIT) ?: self::DEFAULT_LIMIT)),
        ];
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.product-grid';
    }
}
