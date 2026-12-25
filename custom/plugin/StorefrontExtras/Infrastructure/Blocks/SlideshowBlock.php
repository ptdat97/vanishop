<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Catalog\Contracts\ContentImages;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\StorefrontBlock;
use Modules\Storefront\Contracts\StorefrontBlockConfig;
use Plugin\StorefrontExtras\Infrastructure\ExtrasImageSizes;
use Plugin\StorefrontExtras\Infrastructure\Products;

/**
 * Trình chiếu ảnh + chữ (reference-parity §3.16-4): tối đa SLIDES slide; trượt ngang bằng CSS scroll-snap,
 * JS tự chuyển theo `interval`. Slide thiếu ảnh bị bỏ.
 */
final class SlideshowBlock implements StorefrontBlock, StorefrontBlockConfig
{
    use MobileImageConfig;

    private const string IMAGE_FIELD = 'media';

    private const string IMAGE_ROWS = 'slides';

    public const int SLIDES = 5;

    /** `split`: chữ cạnh ảnh; `cover`: ảnh hết chiều ngang màn hình, chữ và nút trên ảnh. */
    private const array LAYOUTS = ['split' => 'vani-storefront-extras::texts.slideshow_block.layout_split', 'cover' => 'vani-storefront-extras::texts.slideshow_block.layout_cover'];

    public function __construct(private readonly ContentImages $contentImages) {}

    public function type(): string
    {
        return 'extras_slideshow';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.slideshow_block.image_slideshow');
    }

    public function fields(): array
    {
        $fields = [FieldDefinition::int('interval', __('vani-storefront-extras::texts.slideshow_block.auto_advance_after_seconds'), help: __('vani-storefront-extras::texts.slideshow_block.text_0_no_auto_advance_default'))];
        $fields[] = FieldDefinition::select('layout', 'vani-storefront-extras::texts.slideshow_block.layout', self::LAYOUTS);
        $fields[] = FieldDefinition::repeater('slides', 'vani-storefront-extras::texts.repeater.slides', [
            FieldDefinition::media('media', 'vani-storefront-extras::texts.repeater.image'),
            FieldDefinition::media('media_mobile', 'vani-storefront-extras::texts.repeater.mobile_image'),
            FieldDefinition::string('title', 'vani-storefront-extras::texts.repeater.title', max: 120),
            FieldDefinition::string('text', 'vani-storefront-extras::texts.repeater.text', max: 200),
            FieldDefinition::string('link', 'vani-storefront-extras::texts.repeater.link', max: 300),
            FieldDefinition::string('label', 'vani-storefront-extras::texts.repeater.button', max: 40),
        ], max: self::SLIDES);

        return $fields;
    }

    public function resolve(array $config, string $locale): array
    {
        $layout = ($config['layout'] ?? null) === 'cover' ? 'cover' : 'split';
        $rows = (array) ($config['slides'] ?? []);
        $images = $this->contentImages->resolve(array_map(fn (array $row): array => [
            'desktop' => (int) ($row['media'] ?? 0), 'mobile' => (int) ($row['media_mobile'] ?? 0),
        ], $rows), $layout === 'cover' ? ExtrasImageSizes::COVER : ExtrasImageSizes::HERO);
        $slides = [];
        foreach ($rows as $index => $row) {
            $responsive = $images[$index] ?? null;
            if ($responsive !== null) {
                ['url' => $image, 'srcset' => $srcset] = $responsive['desktop'];
                $slides[] = [
                    'responsive_image' => $responsive, 'image' => $image, 'srcset' => $srcset, 'title' => (string) ($row['title'] ?? ''), 'text' => (string) ($row['text'] ?? ''),
                    'link' => Products::safeUrl($row['link'] ?? ''), 'label' => (string) ($row['label'] ?? ''),
                ];
            }
        }

        return ['layout' => $layout, 'slides' => $slides, 'multiple' => count($slides) > 1, 'interval' => max(0, min(30, (int) ($config['interval'] ?? 6)))];
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.slideshow';
    }
}
