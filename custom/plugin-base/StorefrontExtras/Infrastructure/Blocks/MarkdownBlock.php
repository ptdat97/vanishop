<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Shared\Contracts\RichText;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\StorefrontExtras\Infrastructure\RichTextImages;

/**
 * Nội dung giàu định dạng (reference-parity §3.16-4): Markdown, bỏ HTML thô và link không an toàn (`javascript:`…) —
 * người soạn không chèn được script. Khác khối "Nội dung" của Core (chữ thường).
 */
final class MarkdownBlock implements StorefrontBlock
{
    public function __construct(private readonly RichTextImages $images) {}

    public function type(): string
    {
        return 'extras_markdown';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::texts.markdown_block.markdown_content');
    }

    public function fields(): array
    {
        return [
            FieldDefinition::string('title', __('vani-storefront-extras::texts.markdown_block.title'), max: 120),
            FieldDefinition::richText('body', __('vani-storefront-extras::texts.markdown_block.content_markdown'), required: true, max: 5000, legacyMarkdown: true),
        ];
    }

    public function resolve(array $config, string $locale): array
    {
        return [
            'title' => (string) ($config['title'] ?? ''),
            'html' => $this->images->resize(RichText::renderMarkdown((string) ($config['body'] ?? ''))),
        ];
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.markdown';
    }
}
