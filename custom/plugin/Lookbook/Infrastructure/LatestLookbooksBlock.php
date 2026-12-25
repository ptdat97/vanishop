<?php

declare(strict_types=1);

namespace Plugin\Lookbook\Infrastructure;

use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\Lookbook\Persistence\Lookbook;

/**
 * Khối trang chủ "Lookbook" (đặc tả §3.1): lookbook đang bật mới nhất, 1–12, dạng thẻ hoặc dải ảnh tròn.
 */
final class LatestLookbooksBlock implements StorefrontBlock
{
    private const int MAX = 12;

    private const array STYLES = ['card' => 'vani-lookbook::texts.latest_lookbooks_block.style_card', 'circle' => 'vani-lookbook::texts.latest_lookbooks_block.style_circle'];

    public function __construct(private readonly LookbookPresenter $presenter) {}

    public function type(): string
    {
        return 'lookbook_latest';
    }

    public function label(): string
    {
        return 'Lookbook';
    }

    public function fields(): array
    {
        return [FieldDefinition::string('title', __('vani-lookbook::texts.latest_lookbooks_block.title'), max: 120), FieldDefinition::int('limit', __('vani-lookbook::texts.latest_lookbooks_block.number_lookbooks_1_12'), help: __('vani-lookbook::texts.latest_lookbooks_block.default_3')), FieldDefinition::select('style', 'vani-lookbook::texts.latest_lookbooks_block.style', self::STYLES)];
    }

    public function resolve(array $config, string $locale): array
    {
        $limit = max(1, min(self::MAX, (int) ($config['limit'] ?? 3) ?: 3));
        $lookbooks = Lookbook::query()->visible()->with('images')->orderByDesc('id')->limit($limit)->get()->all();

        return ['title' => (string) ($config['title'] ?? ''), 'style' => ($config['style'] ?? null) === 'circle' ? 'circle' : 'card', 'lookbooks' => $this->presenter->summaries($lookbooks, $locale)];
    }

    public function view(): string
    {
        return 'vani-lookbook::blocks.latest';
    }
}
