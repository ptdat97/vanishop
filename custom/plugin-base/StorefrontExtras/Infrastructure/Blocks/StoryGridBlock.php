<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Catalog\Contracts\ContentImages;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\StorefrontBlock;
use Modules\Storefront\Contracts\StorefrontBlockConfig;
use Plugin\StorefrontExtras\Infrastructure\ExtrasImageSizes;
use Plugin\StorefrontExtras\Infrastructure\Links;
use Plugin\StorefrontExtras\Infrastructure\Products;
use Plugin\StorefrontExtras\Infrastructure\Tone;

/**
 * Lưới câu chuyện (chất liệu, thương hiệu, cộng đồng): ô đầu lớn, các ô sau nhỏ; hoặc dải trượt ngang. Ô thiếu ảnh bị bỏ.
 */
final class StoryGridBlock implements StorefrontBlock, StorefrontBlockConfig
{
    use MobileImageConfig;

    private const string IMAGE_FIELD = 'media';

    private const string IMAGE_ROWS = 'stories';

    private const int STORIES = 7;

    private const array LAYOUTS = ['mosaic' => 'vani-storefront-extras::texts.story_grid_block.layout_mosaic', 'rail' => 'vani-storefront-extras::texts.story_grid_block.layout_rail'];

    public function __construct(private readonly ContentImages $contentImages) {}

    public function type(): string
    {
        return 'extras_story_grid';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.story_grid_block.story_grid');
    }

    public function fields(): array
    {
        return [
            FieldDefinition::string('overline', 'vani-storefront-extras::texts.repeater.overline', max: 60),
            FieldDefinition::string('title', 'vani-storefront-extras::texts.repeater.title', max: 120),
            FieldDefinition::select('layout', 'vani-storefront-extras::texts.banner_grid_block.layout', self::LAYOUTS),
            Tone::field(),
            FieldDefinition::repeater('stories', 'vani-storefront-extras::texts.repeater.stories', [
                FieldDefinition::media('media', 'vani-storefront-extras::texts.repeater.image'),
                FieldDefinition::media('media_mobile', 'vani-storefront-extras::texts.repeater.mobile_image'),
                FieldDefinition::string('title', 'vani-storefront-extras::texts.repeater.title', max: 80),
                FieldDefinition::string('text', 'vani-storefront-extras::texts.repeater.text', max: 160),
                FieldDefinition::string('link', 'vani-storefront-extras::texts.repeater.link', max: 300),
            ], max: self::STORIES),
            Links::field(),
        ];
    }

    public function resolve(array $config, string $locale): array
    {
        $rows = array_slice((array) ($config['stories'] ?? []), 0, self::STORIES);
        $images = $this->contentImages->resolve(array_map(fn (array $row): array => [
            'desktop' => (int) ($row['media'] ?? 0), 'mobile' => (int) ($row['media_mobile'] ?? 0),
        ], $rows), ExtrasImageSizes::BANNER);
        $stories = [];
        foreach ($rows as $index => $row) {
            if (isset($images[$index])) {
                $stories[] = [
                    'image' => $images[$index]['desktop'], 'image_mobile' => $images[$index]['mobile'] ?? null,
                    'title' => trim((string) ($row['title'] ?? '')), 'text' => trim((string) ($row['text'] ?? '')),
                    'link' => Products::safeUrl($row['link'] ?? ''),
                ];
            }
        }

        return [
            'overline' => trim((string) ($config['overline'] ?? '')),
            'title' => trim((string) ($config['title'] ?? '')),
            'layout' => ($config['layout'] ?? null) === 'rail' ? 'rail' : 'mosaic',
            'tone' => Tone::of($config),
            'links' => Links::of($config),
            'stories' => $stories,
        ];
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.story-grid';
    }
}
