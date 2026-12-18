<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Contracts\SharedPageData;
use Plugin\Cms\CmsServiceProvider;
use Plugin\Cms\Persistence\Page;

/**
 * Link trang CMS ở header/footer storefront.
 * Dựng một lần cho mọi trang (`SharedPageData`): hết hiệu lực cùng lượt xoá cache trang khi thuộc tính điều hướng đổi, và
 * đúng lúc trang hẹn giờ được đăng. Scoped: đọc một lần mỗi request.
 */
final class Navigation
{
    /** @var array{header: list<array{label: string, url: string}>, footer: list<array{label: string, url: string}>}|null */
    private ?array $links = null;

    public function __construct(private readonly SharedPageData $shared, private readonly PublishSchedule $schedule) {}

    /**
     * @return array{header: list<array{label: string, url: string}>, footer: list<array{label: string, url: string}>}
     */
    public function links(): array
    {
        app(PageCacheTags::class)->add(CmsServiceProvider::TAG_NAVIGATION);
        if ($this->links !== null) {
            return $this->links;
        }
        /** @var array{header: list<array{label: string, slug: string}>, footer: list<array{label: string, slug: string}>} $data */
        $data = $this->shared->remember(CmsServiceProvider::TAG_NAVIGATION, function (): array {
            $this->schedule->limitPageCache(Page::class);
            $pages = Page::query()->published()->where(fn (Builder $query) => $query->where('show_in_header', true)->orWhere('show_in_footer', true))
                ->orderBy('sort_order')->orderBy('title')->get(['title', 'slug', 'show_in_header', 'show_in_footer']);

            return [
                'header' => $pages->where('show_in_header', true)->map(fn (Page $page): array => ['label' => $page->title, 'slug' => $page->slug])->values()->all(),
                'footer' => $pages->where('show_in_footer', true)->map(fn (Page $page): array => ['label' => $page->title, 'slug' => $page->slug])->values()->all(),
            ];
        });

        $url = fn (array $link): array => ['label' => $link['label'], 'url' => LocalizedUrls::route('storefront.p.vani-cms.page', $link['slug'])];
        $header = array_map($url, $data['header']);

        return $this->links = ['header' => $header, 'footer' => array_map($url, $data['footer'])];
    }
}
