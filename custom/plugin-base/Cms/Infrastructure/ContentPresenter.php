<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Illuminate\Support\Facades\App;
use Modules\Catalog\Contracts\ContentImages;
use Modules\Catalog\Contracts\Data\MediaData;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StoreClock;
use Modules\Storefront\Contracts\ProductCards;
use Plugin\Cms\CmsServiceProvider;
use Plugin\Cms\Persistence\Category;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\Post;

/**
 * Dữ liệu trang/bài viết cho storefront (Blade + Storefront API).
 */
final class ContentPresenter
{
    public function __construct(
        private readonly Markdown $markdown,
        private readonly CmsMedia $media,
        private readonly ProductCards $products,
        private readonly ContentImages $contentImages,
    ) {}

    /**
     * @return array{slug: string, name: string, description: ?string, description_html?: string, url: string, meta_title: string, meta_description: ?string}
     */
    public function category(Category $category, ?string $locale = null): array
    {
        $locale ??= App::getLocale();
        $name = (string) $category->text('name', $locale);
        app(PageCacheTags::class)->add(CmsServiceProvider::TAG_CATEGORY.$category->id);

        $description = RichText::description($category->text('description', $locale));

        return [
            'slug' => $category->slugIn($locale), 'name' => $name, ...$description,
            'url' => LocalizedUrls::route('storefront.p.vani-cms.post', $category->slugIn($locale), $locale),
            'meta_title' => $category->text('meta_title', $locale) ?: $name, 'meta_description' => $category->text('meta_description', $locale) ?: $description['description'],
        ];
    }

    /**
     * Chuyên mục cho Storefront API: thêm đường dẫn từng ngôn ngữ và ngôn ngữ đã dịch (G53). Blade không cần nên tách riêng —
     * trang ngôn ngữ mặc định không đọc bảng bản dịch.
     *
     * @return array<string, mixed>
     */
    public function apiCategory(Category $category): array
    {
        return [...$this->category($category), 'slugs' => $category->slugs(), 'locales' => $category->translatedLocales()];
    }

    /**
     * @return array<string, mixed>
     */
    public function page(Page $page): array
    {
        app(PageCacheTags::class)->add(CmsServiceProvider::TAG_PAGE.$page->id);
        $locale = App::getLocale();
        $title = (string) $page->text('title', $locale);
        $body = (string) $page->text('body', $locale);

        return [
            'slug' => $page->slugIn($locale), 'slugs' => $page->slugs(), 'locales' => $page->translatedLocales(), 'title' => $title, 'html' => $this->markdown->html($body),
            'meta_title' => $page->text('meta_title', $locale) ?: $title,
            'meta_description' => $page->text('meta_description', $locale) ?: $this->markdown->plain($body),
            'url' => LocalizedUrls::route('storefront.p.vani-cms.page', $page->slugIn($locale), $locale),
            'updated_at' => StoreClock::iso($page->updated_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function postSummary(Post $post): array
    {
        return $this->postSummaryWithCover($post, $this->media->cover($post), App::getLocale());
    }

    /**
     * @param  list<Post>  $posts
     * @return list<array<string, mixed>>
     */
    public function postSummaries(array $posts, ?string $locale = null): array
    {
        $locale ??= App::getLocale();
        app(PageCacheTags::class)->add(CmsServiceProvider::TAG_POSTS);
        $covers = $this->media->covers($posts);

        return array_map(
            fn (Post $post): array => $this->postSummaryWithCover($post, $covers[$post->cover_media_id ?? 0] ?? null, $locale),
            $posts,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function postSummaryWithCover(Post $post, ?MediaData $cover, string $locale): array
    {
        $tags = [CmsServiceProvider::TAG_POST.$post->id];
        if ($post->category_id !== null) {
            $tags[] = CmsServiceProvider::TAG_CATEGORY.$post->category_id;
        }
        app(PageCacheTags::class)->add(...$tags);

        return [
            'slug' => $post->slugIn($locale), 'title' => (string) $post->text('title', $locale),
            'excerpt' => $post->text('excerpt', $locale) ?: $this->markdown->plain((string) $post->text('body', $locale), 200),
            'cover_url' => $post->cover_media_id === null ? $this->media->coverUrl($post) : $cover?->urlFor(1600),
            'cover_srcset' => $cover?->srcset(), 'cover_width' => $cover?->width, 'cover_height' => $cover?->height,
            'url' => LocalizedUrls::route('storefront.p.vani-cms.post', $post->slugIn($locale), $locale),
            'published_at' => StoreClock::iso($post->published_at),
            'published_date' => StoreClock::format($post->published_at, 'date'),
            'category' => $post->category === null ? null : ['slug' => $post->category->slugIn($locale), 'name' => (string) $post->category->text('name', $locale), 'url' => LocalizedUrls::route('storefront.p.vani-cms.post', $post->category->slugIn($locale), $locale)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function post(Post $post): array
    {
        $locale = App::getLocale();
        $body = (string) $post->text('body', $locale);

        return [
            ...$this->postSummary($post),
            'slugs' => $post->slugs(), 'locales' => $post->translatedLocales(),
            'cover_url' => $this->media->coverUrl($post, CmsImageSizes::POST_COVER),
            'responsive_image' => $this->contentImages->resolve([[
                'desktop' => (int) $post->cover_media_id, 'mobile' => (int) $post->cover_mobile_media_id,
            ]])[0] ?? null,
            'html' => $this->markdown->html($body),
            'meta_title' => $post->text('meta_title', $locale) ?: $post->text('title', $locale),
            'meta_description' => $post->text('meta_description', $locale) ?: ($post->text('excerpt', $locale) ?: $this->markdown->plain($body)),
            // Sản phẩm gắn cuối bài (1.4.0): thẻ sản phẩm của Core, mẫu ẩn/ngừng bán tự bỏ.
            'products' => ($ids = array_slice(array_map('intval', (array) $post->product_ids), 0, Post::MAX_PRODUCTS)) === [] ? [] : $this->products->forIds($ids, $locale),
        ];
    }
}
