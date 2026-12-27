<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Catalog\Contracts\ContentImages;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\BlockLayout;
use Modules\Storefront\Contracts\StorefrontBlock;
use Modules\Storefront\Contracts\StorefrontBlockConfig;
use Plugin\StorefrontExtras\Infrastructure\Categories;
use Plugin\StorefrontExtras\Infrastructure\ExtrasImageSizes;

/**
 * Nhóm danh mục: mỗi ô một danh mục, danh mục con lấy từ cây danh mục. Ảnh của ô ghi đè ảnh danh mục; danh mục ẩn bị bỏ.
 */
final class CategoryTilesBlock implements StorefrontBlock, StorefrontBlockConfig
{
    use MobileImageConfig;

    private const string IMAGE_FIELD = 'media';

    private const string IMAGE_ROWS = 'tiles';

    private const int TILES = 6;

    private const int CHILDREN = 6;

    public function __construct(
        private readonly Categories $categories,
        private readonly ContentImages $contentImages,
        private readonly MediaUrls $media,
    ) {}

    public function type(): string
    {
        return 'extras_category_tiles';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.category_tiles_block.category_tiles');
    }

    public function fields(): array
    {
        return [
            FieldDefinition::string('title', 'vani-storefront-extras::texts.repeater.title', max: 120),
            FieldDefinition::repeater('tiles', 'vani-storefront-extras::texts.repeater.tiles', [
                FieldDefinition::select('category', 'vani-storefront-extras::texts.products.category', array_column($this->categories->all(app()->getLocale()), 'name', 'id')),
                FieldDefinition::media('media', 'vani-storefront-extras::texts.category_tiles_block.image', help: 'vani-storefront-extras::texts.category_tiles_block.image_help'),
                FieldDefinition::media('media_mobile', 'vani-storefront-extras::texts.repeater.mobile_image'),
            ], max: self::TILES),
            BlockLayout::field(),
        ];
    }

    public function resolve(array $config, string $locale): array
    {
        $available = $this->categories->all($locale);
        $rows = array_filter(
            array_slice((array) ($config['tiles'] ?? []), 0, self::TILES),
            fn (array $row): bool => isset($available[(int) ($row['category'] ?? 0)]),
        );
        $chosen = $this->contentImages->resolve(array_map(fn (array $row): array => [
            'desktop' => (int) ($row['media'] ?? 0), 'mobile' => (int) ($row['media_mobile'] ?? 0),
        ], $rows), ExtrasImageSizes::BANNER);
        $covers = $this->media->resized(array_filter(array_map(
            fn (array $row): string => (string) $available[(int) $row['category']]['image_url'],
            array_diff_key($rows, $chosen),
        )), ExtrasImageSizes::BANNER);

        $tiles = [];
        foreach ($rows as $index => $row) {
            $category = $available[(int) $row['category']];
            $tiles[] = [
                'id' => $category['id'], 'name' => $category['name'], 'slug' => $category['slug'],
                'image' => $chosen[$index]['desktop'] ?? $covers[$index] ?? null,
                'image_mobile' => $chosen[$index]['mobile'] ?? null,
                'children' => array_map(
                    fn (array $child): array => ['id' => $child['id'], 'name' => $child['name'], 'slug' => $child['slug']],
                    array_slice($category['children'], 0, self::CHILDREN),
                ),
            ];
        }

        return ['title' => trim((string) ($config['title'] ?? '')), 'layout' => BlockLayout::of($config, BlockLayout::GRID), 'tiles' => $tiles];
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.category-tiles';
    }
}
