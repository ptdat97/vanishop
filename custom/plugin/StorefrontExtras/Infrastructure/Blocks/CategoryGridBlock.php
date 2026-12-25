<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Catalog\Contracts\MediaUrls;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\StorefrontExtras\Infrastructure\Categories;
use Plugin\StorefrontExtras\Infrastructure\ExtrasImageSizes;

final class CategoryGridBlock implements StorefrontBlock
{
    private const int SLOTS = 6;

    public function __construct(private readonly Categories $categories, private readonly MediaUrls $media) {}

    public function type(): string
    {
        return 'extras_category_grid';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::storefront.category_grid');
    }

    public function fields(): array
    {
        $choices = array_column($this->categories->all(app()->getLocale()), 'name', 'id');
        $fields = [FieldDefinition::string('title', __('vani-storefront-extras::texts.product_tabs_block.title'), max: 120)];
        foreach (range(1, self::SLOTS) as $position) {
            $fields[] = FieldDefinition::select("category_{$position}", __('vani-storefront-extras::storefront.category_position', ['position' => $position]), $choices);
        }

        return $fields;
    }

    public function resolve(array $config, string $locale): array
    {
        $available = $this->categories->all($locale);
        $selected = [];
        foreach (range(1, self::SLOTS) as $position) {
            $id = (int) ($config["category_{$position}"] ?? 0);
            if (isset($available[$id])) {
                $selected[$id] = array_diff_key($available[$id], ['children' => true]);
            }
        }

        $urls = array_filter(array_column($selected, 'image_url', 'id'));
        $images = $this->media->resized($urls, ExtrasImageSizes::CATEGORY);
        foreach ($selected as $id => $category) {
            $selected[$id]['image_url'] = $images[$id]['url'] ?? null;
        }

        return ['title' => (string) ($config['title'] ?? ''), 'categories' => array_values($selected)];
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.category-grid';
    }
}
