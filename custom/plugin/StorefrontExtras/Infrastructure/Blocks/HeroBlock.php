<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Catalog\Contracts\MediaUrls;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\StorefrontBlock;

/**
 * Banner chính (ảnh + tiêu đề + nút). Mã `hero` giữ từ khi còn là khối Core (trước 0.5.184) để cấu hình đã lưu dùng tiếp.
 */
final class HeroBlock implements StorefrontBlock
{
    public const string TYPE = 'hero';

    public function __construct(private readonly MediaUrls $media) {}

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
            FieldDefinition::string('link_label', __('vani-storefront-extras::texts.hero_block.button_text'), max: 40),
            FieldDefinition::string('link_url', __('vani-storefront-extras::texts.hero_block.button_link'), help: __('vani-storefront-extras::texts.hero_block.path_within_website_thuong_hieu'), max: 300),
        ];
    }

    public function resolve(array $config, string $locale): array
    {
        $link = (string) ($config['link_url'] ?? '');

        return [
            'title' => (string) ($config['title'] ?? ''),
            'subtitle' => (string) ($config['subtitle'] ?? ''),
            'imageUrl' => ($image = is_numeric($config['image'] ?? null) ? (int) $config['image'] : null) !== null ? $this->media->image($image, 1600) ?? '' : '',
            'imageSrcset' => $image !== null ? $this->media->srcset($image) : '',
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
