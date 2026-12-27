<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Catalog\Contracts\ContentImages;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\StorefrontBlock;
use Modules\Storefront\Contracts\StorefrontBlockConfig;
use Plugin\StorefrontExtras\Infrastructure\ExtrasImageSizes;
use Plugin\StorefrontExtras\Infrastructure\Products;

/**
 * Video hero (đặc tả §3.3): video mp4/webm (máy tính + di động), poster, nội dung phủ, nút. Tự phát luôn tắt tiếng;
 * không tự phát hoặc "giảm chuyển động" → poster + nút phát. Video chọn từ Thư viện ảnh (id). Không có video hợp lệ →
 * không render khối.
 */
final class VideoHeroBlock implements StorefrontBlock, StorefrontBlockConfig
{
    public function __construct(private readonly MediaDirectory $media, private readonly MediaUrls $urls, private readonly ContentImages $contentImages) {}

    public function type(): string
    {
        return 'extras_video_hero';
    }

    public function label(): string
    {
        return 'Video hero';
    }

    public function fields(): array
    {
        return [
            FieldDefinition::video('video', __('vani-storefront-extras::texts.video_hero_block.video_desktop'), required: true, help: __('vani-storefront-extras::texts.video_hero_block.from_media_library_mp4_h')),
            FieldDefinition::video('video_mobile', __('vani-storefront-extras::texts.video_hero_block.video_mobile'), help: __('vani-storefront-extras::texts.video_hero_block.leave_empty_use_desktop_video')),
            FieldDefinition::media('poster', __('vani-storefront-extras::texts.video_hero_block.poster_image'), help: __('vani-storefront-extras::texts.video_hero_block.from_media_library_shown_before')),
            FieldDefinition::media('poster_mobile', 'vani-storefront-extras::texts.repeater.mobile_image'),
            FieldDefinition::string('title', __('vani-storefront-extras::texts.video_hero_block.overlay_title'), max: 120),
            FieldDefinition::text('text', __('vani-storefront-extras::texts.video_hero_block.overlay_text'), max: 300),
            FieldDefinition::string('cta_label', __('vani-storefront-extras::texts.video_hero_block.button_text'), max: 40),
            FieldDefinition::string('cta_url', __('vani-storefront-extras::texts.video_hero_block.button_link'), max: 300),
            FieldDefinition::bool('autoplay', __('vani-storefront-extras::texts.video_hero_block.autoplay_muted')),
            FieldDefinition::bool('loop', __('vani-storefront-extras::texts.video_hero_block.loop')),
        ];
    }

    public function resolve(array $config, string $locale): array
    {
        $videos = $this->media->find(array_values(array_filter([(int) ($config['video'] ?? 0), (int) ($config['video_mobile'] ?? 0)])));
        $source = function (string $key) use ($config, $videos): ?array {
            $media = $videos[(int) ($config[$key] ?? 0)] ?? null;

            return $media !== null && $media->isVideo() ? ['src' => $media->url, 'type' => $media->mimeType] : null;
        };
        $video = $source('video') ?? throw new \InvalidArgumentException('Chưa chọn video (MP4/WebM) từ Thư viện ảnh.');

        $posterId = (int) ($config['poster'] ?? 0);
        $mobilePoster = (int) ($config['poster_mobile'] ?? 0);
        $poster = $posterId > 0
            ? ($this->contentImages->resolve([['desktop' => $posterId, 'mobile' => $mobilePoster]], ExtrasImageSizes::HERO)[0] ?? null)
            : null;
        if ($poster === null && ($videoPoster = $this->urls->poster((int) $config['video'])) !== null) {
            $desktop = $this->urls->resized([$videoPoster], ExtrasImageSizes::HERO)[0] ?? null;
            if ($desktop !== null) {
                $poster = ['desktop' => $desktop];
                $mobile = $mobilePoster > 0
                    ? ($this->contentImages->resolve([['desktop' => $mobilePoster]], ExtrasImageSizes::HERO)[0]['desktop'] ?? null)
                    : null;
                if ($mobile !== null && $mobile['url'] !== $desktop['url']) {
                    $poster['mobile'] = $mobile;
                }
            }
        }

        return [
            'responsive_image' => $poster,
            'video' => $video,
            'videoMobile' => $source('video_mobile'),
            // Chưa chọn poster → ảnh poster của video Thư viện (Core chụp khung hình khi tải lên, 1.7.0).
            'poster' => $poster['desktop']['url'] ?? '',
            'title' => (string) ($config['title'] ?? ''),
            'text' => (string) ($config['text'] ?? ''),
            'ctaLabel' => (string) ($config['cta_label'] ?? ''),
            'ctaUrl' => Products::safeUrl($config['cta_url'] ?? ''),
            'autoplay' => (bool) ($config['autoplay'] ?? false),
            'loop' => (bool) ($config['loop'] ?? false),
        ];
    }

    public function validateConfig(array $config): array
    {
        if (! empty($config['poster_mobile']) && empty($config['poster']) && $this->urls->poster((int) ($config['video'] ?? 0)) === null) {
            return ['poster' => __('vani-storefront-extras::texts.repeater.main_image_required')];
        }

        return [];
    }

    public function normalizeConfig(array $config): array
    {
        return $config;
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.video-hero';
    }
}
