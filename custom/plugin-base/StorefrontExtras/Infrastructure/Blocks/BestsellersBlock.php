<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\PrefetchesProductCards;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\StorefrontExtras\Infrastructure\Bestsellers;

/** Bán chạy dạng lưới (đặc tả §3.1); cách tính ở {@see Bestsellers}. */
final class BestsellersBlock implements PrefetchesProductCards, StorefrontBlock
{
    public function __construct(private readonly Bestsellers $bestsellers) {}

    public function type(): string
    {
        return 'extras_bestsellers';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.bestsellers_block.best_sellers');
    }

    public function fields(): array
    {
        return [
            FieldDefinition::string('title', __('vani-storefront-extras::texts.bestsellers_block.title'), max: 120),
            FieldDefinition::int('limit', __('vani-storefront-extras::texts.bestsellers_block.number_products_1_24'), help: __('vani-storefront-extras::texts.bestsellers_block.default_8')),
            FieldDefinition::select('days', __('vani-storefront-extras::texts.bestsellers_block.calculated_over'), ['7' => __('vani-storefront-extras::texts.bestsellers_block.text_7_days'), '30' => __('vani-storefront-extras::texts.bestsellers_block.text_30_days'), '90' => __('vani-storefront-extras::texts.bestsellers_block.text_90_days')]),
        ];
    }

    public function productIds(array $config, string $locale): array
    {
        return $this->bestsellers->productIds(self::limit($config), $locale, self::days($config));
    }

    public function resolve(array $config, string $locale): array
    {
        return ['title' => (string) ($config['title'] ?? ''), 'products' => $this->bestsellers->cards(self::limit($config), $locale, self::days($config))];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function limit(array $config): int
    {
        return max(1, min(24, (int) ($config['limit'] ?? 8) ?: 8));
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
        return 'vani-storefront-extras::blocks.products';
    }
}
