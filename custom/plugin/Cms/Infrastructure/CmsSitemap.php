<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Illuminate\Contracts\Database\Query\Builder;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Contracts\SitemapProvider;
use Plugin\Cms\Persistence\Category;
use Plugin\Cms\Persistence\Content;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\Post;

final class CmsSitemap implements SitemapProvider
{
    public function urls(int $limit): array
    {
        $urls = [];
        foreach (Page::query()->published()->with('translations')->orderBy('id')->limit($limit)->get() as $page) {
            array_push($urls, ...$this->localized('storefront.p.vani-cms.page', $page));
        }

        if (count($urls) < $limit && Post::query()->published()->exists()) {
            $urls[] = LocalizedUrls::route('storefront.p.vani-cms.blog', [], StoreLocale::default());
            // Chuyên mục có bài công khai (1.4.0).
            $categories = Category::query()->whereHas('posts', fn (Builder $query) => $query->published())->with('translations')->orderBy('sort_order')->limit($limit)->get();
            $posts = Post::query()->published()->with('translations')->orderByDesc('published_at')->limit($limit)->get();
            foreach ([...$categories, ...$posts] as $item) {
                array_push($urls, ...$this->localized('storefront.p.vani-cms.post', $item));
            }
        }

        return array_slice($urls, 0, $limit);
    }

    /**
     * URL của các ngôn ngữ đã dịch; bản chưa dịch là `noindex` nên không vào sitemap (ADR-038 §6).
     *
     * @return list<string>
     */
    private function localized(string $route, Content|Category $item): array
    {
        return array_map(fn (string $locale): string => LocalizedUrls::route($route, $item->slugIn($locale), $locale), $item->translatedLocales());
    }
}
