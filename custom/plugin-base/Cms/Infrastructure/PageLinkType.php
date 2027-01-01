<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Modules\Shared\Support\LocalizedUrls;
use Plugin\Cms\CmsServiceProvider;
use Plugin\Cms\Persistence\Page;

final class PageLinkType extends ContentLinkType
{
    public function type(): string
    {
        return 'page';
    }

    public function label(): string
    {
        return __('vani-cms::texts.page_link_type.content_page');
    }

    protected function query(): Builder
    {
        return Page::query();
    }

    protected function pageTag(): string
    {
        return CmsServiceProvider::TAG_PAGE;
    }

    protected function url(string $slug, string $locale): string
    {
        return LocalizedUrls::route('storefront.p.vani-cms.page', $slug, $locale);
    }
}
