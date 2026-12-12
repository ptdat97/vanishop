<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Support\LocalizedUrls;
use Plugin\Cms\CmsServiceProvider;
use Plugin\Cms\Persistence\Page;

/**
 * Link trang CMS ở header/footer storefront.
 * Cache 5 phút; đổi thuộc tính điều hướng hoặc xoá trang sẽ forget(). Scoped: đọc cache một lần mỗi request.
 */
final class Navigation
{
    private const string CACHE_KEY = 'plg:cms:navigation';

    /** @var array{header: list<array{label: string, url: string}>, footer: list<array{label: string, url: string}>}|null */
    private ?array $links = null;

    /**
     * @return array{header: list<array{label: string, url: string}>, footer: list<array{label: string, url: string}>}
     */
    public function links(): array
    {
        app(PageCacheTags::class)->add(CmsServiceProvider::TAG_NAVIGATION);
        if ($this->links !== null) {
            return $this->links;
        }
        // Tươi 5 phút, sau đó trả bản cũ trong lúc tính lại nền (chống dồn tải, §6b L59); lưu trang thì forget() ngay.
        /** @var array{header: list<array{label: string, slug: string}>, footer: list<array{label: string, slug: string}>} $data */
        $data = Cache::flexible(self::CACHE_KEY, [300, 900], function (): array {
            $pages = Page::query()->published()->where(fn (Builder $query) => $query->where('show_in_header', true)->orWhere('show_in_footer', true))
                ->orderBy('sort_order')->orderBy('title')->get(['title', 'slug', 'show_in_header', 'show_in_footer']);

            return [
                'header' => $pages->where('show_in_header', true)->map(fn (Page $page): array => ['label' => $page->title, 'slug' => $page->slug])->values()->all(),
                'footer' => $pages->where('show_in_footer', true)->map(fn (Page $page): array => ['label' => $page->title, 'slug' => $page->slug])->values()->all(),
            ];
        }, ['seconds' => 30]);

        $url = fn (array $link): array => ['label' => $link['label'], 'url' => LocalizedUrls::route('storefront.p.vani-cms.page', $link['slug'])];
        $header = array_map($url, $data['header']);

        return $this->links = ['header' => $header, 'footer' => array_map($url, $data['footer'])];
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
