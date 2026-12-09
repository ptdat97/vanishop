<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Illuminate\Support\HtmlString;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\StorefrontBlock;
use Modules\Storefront\Contracts\StorefrontBlockConfig;
use Plugin\StorefrontExtras\Infrastructure\RichTextRenderer;

/**
 * Đoạn văn bản định dạng (HTML đã làm sạch; tài liệu JSON cũ được dựng lại an toàn). Mã `rich_text` giữ từ khi còn là
 * khối Core (trước 0.5.184). Giới hạn MAX_TEXT_LENGTH chữ hiển thị (trường cho phép tới 50 000 ký tự gồm thẻ HTML).
 */
final class RichTextBlock implements StorefrontBlock, StorefrontBlockConfig
{
    public const int MAX_TEXT_LENGTH = 5000;

    public function type(): string
    {
        return 'rich_text';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.rich_text_block.text_block');
    }

    public function fields(): array
    {
        return [FieldDefinition::string('title', __('vani-storefront-extras::texts.rich_text_block.title'), max: 120), FieldDefinition::richText('body', __('vani-storefront-extras::texts.rich_text_block.content'), required: true, max: 50_000)];
    }

    public function resolve(array $config, string $locale): array
    {
        $body = (string) ($config['body'] ?? '');

        return [
            'title' => (string) ($config['title'] ?? ''),
            'bodyHtml' => new HtmlString(RichTextRenderer::render($body)),
        ];
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.rich-text';
    }

    public function validateConfig(array $config): array
    {
        return RichTextRenderer::textLength((string) ($config['body'] ?? '')) > self::MAX_TEXT_LENGTH
            ? ['body' => __('vani-storefront-extras::texts.rich_text_block.content_too_long', ['max' => self::MAX_TEXT_LENGTH])]
            : [];
    }

    public function normalizeConfig(array $config): array
    {
        if (array_key_exists('body', $config)) {
            $config['body'] = RichTextRenderer::stored((string) $config['body']);
        }

        return $config;
    }
}
