<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\App;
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
    /** @var array<string, array{header: list<array{label: string, url: string}>, footer: list<array{label: string, url: string}>}> theo ngôn ngữ */
    private array $links = [];

    public function __construct(private readonly SharedPageData $shared, private readonly PublishSchedule $schedule) {}

    /**
     * @return array{header: list<array{label: string, url: string}>, footer: list<array{label: string, url: string}>}
     */
    public function links(?string $locale = null): array
    {
        app(PageCacheTags::class)->add(CmsServiceProvider::TAG_NAVIGATION);
        $locale ??= App::getLocale();
        if (isset($this->links[$locale])) {
            return $this->links[$locale];
        }
        /** @var array{header: list<array{label: string, slug: string}>, footer: list<array{label: string, slug: string}>} $data */
        $data = $this->shared->remember(CmsServiceProvider::TAG_NAVIGATION.':'.$locale, function () use ($locale): array {
            // Ghi trong lúc tính: bản nhớ chỉ tính lại khi menu trang đổi, không theo mọi lượt xoá cache.
            app(PageCacheTags::class)->add(CmsServiceProvider::TAG_NAVIGATION);
            $pages = $this->schedule->live(Page::query()->publishedOrScheduled()->where(fn (Builder $query) => $query->where('show_in_header', true)->orWhere('show_in_footer', true))
                ->withTexts($locale)->orderBy('sort_order')->orderBy('title')->get(['id', 'title', 'slug', 'show_in_header', 'show_in_footer', 'status', 'published_at']));
            $link = fn (Page $page): array => ['label' => (string) $page->text('title', $locale), 'slug' => $page->slugIn($locale)];

            return [
                'header' => $pages->where('show_in_header', true)->map($link)->values()->all(),
                'footer' => $pages->where('show_in_footer', true)->map($link)->values()->all(),
            ];
        });

        $url = fn (array $link): array => ['label' => $link['label'], 'url' => LocalizedUrls::route('storefront.p.vani-cms.page', $link['slug'], $locale)];
        $header = array_map($url, $data['header']);

        return $this->links[$locale] = ['header' => $header, 'footer' => array_map($url, $data['footer'])];
    }
}
