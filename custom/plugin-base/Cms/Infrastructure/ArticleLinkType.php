<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Modules\Shared\Support\LocalizedUrls;
use Plugin\Cms\CmsServiceProvider;
use Plugin\Cms\Persistence\Post;

final class ArticleLinkType extends ContentLinkType
{
    public function type(): string
    {
        return 'article';
    }

    public function label(): string
    {
        return __('vani-cms::texts.article_link_type.posts');
    }

    protected function query(): Builder
    {
        return Post::query();
    }

    protected function pageTag(): string
    {
        return CmsServiceProvider::TAG_POST;
    }

    protected function url(string $slug, string $locale): string
    {
        return LocalizedUrls::route('storefront.p.vani-cms.post', $slug, $locale);
    }
}
