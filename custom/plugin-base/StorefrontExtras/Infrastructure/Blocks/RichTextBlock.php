<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Illuminate\Support\HtmlString;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Shared\Contracts\RichText;
use Modules\Storefront\Contracts\StorefrontBlock;
use Modules\Storefront\Contracts\StorefrontBlockConfig;
use Plugin\StorefrontExtras\Infrastructure\RichTextImages;

/**
 * Đoạn văn bản định dạng (HTML đã làm sạch, ảnh Thư viện theo cỡ `storefront-extras.content`). Mã `rich_text` giữ từ
 * khi còn là khối Core (trước 0.5.184). Giới hạn MAX_TEXT_LENGTH chữ hiển thị (trường cho phép tới 50 000 ký tự gồm thẻ HTML).
 */
final class RichTextBlock implements StorefrontBlock, StorefrontBlockConfig
{
    public const int MAX_TEXT_LENGTH = 5000;

    public function __construct(private readonly RichTextImages $images) {}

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
        return [
            'title' => (string) ($config['title'] ?? ''),
            'bodyHtml' => new HtmlString($this->images->resize(RichText::render((string) ($config['body'] ?? '')))),
        ];
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.rich-text';
    }

    public function validateConfig(array $config): array
    {
        return mb_strlen(RichText::plain((string) ($config['body'] ?? ''))) > self::MAX_TEXT_LENGTH
            ? ['body' => __('vani-storefront-extras::texts.rich_text_block.content_too_long', ['max' => self::MAX_TEXT_LENGTH])]
            : [];
    }

    public function normalizeConfig(array $config): array
    {
        return $config;
    }
}
