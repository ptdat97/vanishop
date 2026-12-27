<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Catalog\Contracts\ContentImages;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\StorefrontBlock;
use Modules\Storefront\Contracts\StorefrontBlockConfig;
use Plugin\StorefrontExtras\Infrastructure\ExtrasImageSizes;

/**
 * Banner chính (ảnh + tiêu đề + nút). Mã `hero` giữ từ khi còn là khối Core (trước 0.5.184) để cấu hình đã lưu dùng tiếp.
 */
final class HeroBlock implements StorefrontBlock, StorefrontBlockConfig
{
    use MobileImageConfig;

    private const string IMAGE_FIELD = 'image';

    private const ?string IMAGE_ROWS = null;

    public const string TYPE = 'hero';

    public function __construct(private readonly MediaUrls $media, private readonly ContentImages $contentImages) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.hero_block.hero_banner');
    }

    public function fields(): array
    {
        return [
            FieldDefinition::string('title', __('vani-storefront-extras::texts.hero_block.title'), required: true, max: 120),
            FieldDefinition::text('subtitle', __('vani-storefront-extras::texts.hero_block.short_description'), max: 300),
            FieldDefinition::media('image', __('vani-storefront-extras::texts.hero_block.image'), help: __('vani-storefront-extras::texts.hero_block.choose_from_media_library_responsive')),
            FieldDefinition::media('image_mobile', 'vani-storefront-extras::texts.repeater.mobile_image'),
            FieldDefinition::string('link_label', __('vani-storefront-extras::texts.hero_block.button_text'), max: 40),
            FieldDefinition::string('link_url', __('vani-storefront-extras::texts.hero_block.button_link'), help: __('vani-storefront-extras::texts.hero_block.path_within_website_thuong_hieu'), max: 300),
        ];
    }

    public function resolve(array $config, string $locale): array
    {
        $link = (string) ($config['link_url'] ?? '');
        $image = (int) ($config['image'] ?? 0);
        $responsive = $this->contentImages->resolve([['desktop' => $image, 'mobile' => (int) ($config['image_mobile'] ?? 0)]], ExtrasImageSizes::HERO)[0] ?? null;

        return [
            'title' => (string) ($config['title'] ?? ''),
            'subtitle' => (string) ($config['subtitle'] ?? ''),
            'responsive_image' => $responsive,
            'imageUrl' => $image > 0 ? $this->media->image($image, 1600) ?? '' : '',
            'imageSrcset' => $image > 0 ? $this->media->srcset($image) : '',
            'linkLabel' => (string) ($config['link_label'] ?? ''),
            // Chỉ nhận đường dẫn nội bộ hoặc http(s) — chặn javascript:.
            'linkUrl' => preg_match('#^(/|https?://)#', $link) === 1 ? $link : '',
        ];
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.hero';
    }
}
