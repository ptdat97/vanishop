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
    public function category(Category $category): array
    {
        app(PageCacheTags::class)->add(CmsServiceProvider::TAG_CATEGORY.$category->id);

        $description = RichText::description($category->description);

        return [
            'slug' => $category->slug, 'name' => $category->name, ...$description,
            'url' => LocalizedUrls::route('storefront.p.vani-cms.post', $category->slug),
            'meta_title' => $category->meta_title ?: $category->name, 'meta_description' => $category->meta_description ?: $description['description'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function page(Page $page): array
    {
        app(PageCacheTags::class)->add(CmsServiceProvider::TAG_PAGE.$page->id);

        return [
            'slug' => $page->slug, 'title' => $page->title, 'html' => $this->markdown->html($page->body),
            'meta_title' => $page->meta_title ?: $page->title,
            'meta_description' => $page->meta_description ?: $this->markdown->plain($page->body),
            'url' => LocalizedUrls::route('storefront.p.vani-cms.page', $page->slug),
            'updated_at' => StoreClock::iso($page->updated_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function postSummary(Post $post): array
    {
        return $this->postSummaryWithCover($post, $this->media->cover($post));
    }

    /**
     * @param  list<Post>  $posts
     * @return list<array<string, mixed>>
     */
    public function postSummaries(array $posts): array
    {
        app(PageCacheTags::class)->add(CmsServiceProvider::TAG_POSTS);
        $covers = $this->media->covers($posts);

        return array_map(
            fn (Post $post): array => $this->postSummaryWithCover($post, $covers[$post->cover_media_id ?? 0] ?? null),
            $posts,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function postSummaryWithCover(Post $post, ?MediaData $cover): array
    {
        $tags = [CmsServiceProvider::TAG_POST.$post->id];
        if ($post->category_id !== null) {
            $tags[] = CmsServiceProvider::TAG_CATEGORY.$post->category_id;
        }
        app(PageCacheTags::class)->add(...$tags);

        return [
            'slug' => $post->slug, 'title' => $post->title,
            'excerpt' => $post->excerpt ?: $this->markdown->plain($post->body, 200),
            'cover_url' => $post->cover_media_id === null ? $this->media->coverUrl($post) : $cover?->urlFor(1600),
            'cover_srcset' => $cover?->srcset(), 'cover_width' => $cover?->width, 'cover_height' => $cover?->height,
            'url' => LocalizedUrls::route('storefront.p.vani-cms.post', $post->slug),
            'published_at' => StoreClock::iso($post->published_at),
            'published_date' => StoreClock::format($post->published_at, 'date'),
            'category' => $post->category === null ? null : ['slug' => $post->category->slug, 'name' => $post->category->name, 'url' => LocalizedUrls::route('storefront.p.vani-cms.post', $post->category->slug)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function post(Post $post): array
    {
        return [
            ...$this->postSummary($post),
            'cover_url' => $this->media->coverUrl($post, CmsImageSizes::POST_COVER),
            'responsive_image' => $this->contentImages->resolve([[
                'desktop' => (int) $post->cover_media_id, 'mobile' => (int) $post->cover_mobile_media_id,
            ]])[0] ?? null,
            'html' => $this->markdown->html($post->body),
            'meta_title' => $post->meta_title ?: $post->title,
            'meta_description' => $post->meta_description ?: ($post->excerpt ?: $this->markdown->plain($post->body)),
            // Sản phẩm gắn cuối bài (1.4.0): thẻ sản phẩm của Core, mẫu ẩn/ngừng bán tự bỏ.
            'products' => ($ids = array_slice(array_map('intval', (array) $post->product_ids), 0, Post::MAX_PRODUCTS)) === [] ? [] : $this->products->forIds($ids, App::getLocale()),
        ];
    }
}
