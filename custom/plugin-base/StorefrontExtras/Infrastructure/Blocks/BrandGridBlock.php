<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Catalog\Contracts\CatalogReader;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\StorefrontBlock;

/** Nhóm thương hiệu: logo các thương hiệu đang hiện, theo thứ tự hiển thị. */
final class BrandGridBlock implements StorefrontBlock
{
    public function __construct(private readonly CatalogReader $catalog) {}

    public function type(): string
    {
        return 'brand_grid';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.brand_grid_block.brand_grid');
    }

    public function fields(): array
    {
        return [FieldDefinition::string('title', __('vani-storefront-extras::texts.brand_grid_block.title'), max: 120)];
    }

    public function resolve(array $config, string $locale): array
    {
        return ['title' => trim((string) ($config['title'] ?? '')), 'brands' => $this->catalog->brands()];
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.brand-grid';
    }
}
