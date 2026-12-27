<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Catalog\Contracts\ContentImages;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\BlockLayout;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\StorefrontExtras\Infrastructure\ExtrasImageSizes;
use Plugin\StorefrontExtras\Infrastructure\Links;

/** Nhóm bộ sưu tập: tên trên ảnh bìa của chính bộ sưu tập. Bộ sưu tập ẩn bị bỏ, thiếu ảnh bìa thì hiện trên nền trơn. */
final class CollectionRailBlock implements StorefrontBlock
{
    private const int COLLECTIONS = 10;

    public function __construct(
        private readonly CatalogLookup $catalog,
        private readonly ContentImages $contentImages,
    ) {}

    public function type(): string
    {
        return 'extras_collection_rail';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.collection_rail_block.collection_rail');
    }

    public function fields(): array
    {
        return [
            FieldDefinition::string('title', 'vani-storefront-extras::texts.repeater.title', max: 120),
            FieldDefinition::repeater('collections', 'vani-storefront-extras::texts.products.collections', [
                FieldDefinition::select('collection', 'vani-storefront-extras::storefront.collection', array_column($this->catalog->search('collection', '', app()->getLocale(), 200), 'name', 'id')),
            ], max: self::COLLECTIONS),
            BlockLayout::field(),
            Links::field(),
        ];
    }

    public function resolve(array $config, string $locale): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            fn (array $row): int => (int) ($row['collection'] ?? 0),
            array_slice((array) ($config['collections'] ?? []), 0, self::COLLECTIONS),
        ))));
        $visible = $ids === [] ? [] : $this->catalog->visible('collection', $ids, $locale);
        $images = $visible === [] ? [] : $this->contentImages->resolve($this->catalog->collectionCovers(array_keys($visible)), ExtrasImageSizes::COLLECTION);

        $layout = BlockLayout::of($config, BlockLayout::RAIL);
        $collections = [];
        foreach ($ids as $id) {
            if (isset($visible[$id])) {
                $collections[] = [
                    'id' => $id, 'name' => $visible[$id]['name'], 'slug' => $visible[$id]['slug'],
                    'image' => $images[$id]['desktop'] ?? null, 'image_mobile' => $images[$id]['mobile'] ?? null,
                ];
            }
        }

        return [
            'title' => trim((string) ($config['title'] ?? '')), 'layout' => $layout, 'links' => Links::of($config),
            'collections' => $layout === BlockLayout::MOSAIC ? array_slice($collections, 0, BlockLayout::MOSAIC_MAX) : $collections,
        ];
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.collection-rail';
    }
}
