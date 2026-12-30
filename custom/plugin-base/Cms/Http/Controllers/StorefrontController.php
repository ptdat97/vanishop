<?php

declare(strict_types=1);

namespace Plugin\Cms\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Contracts\PageSeo;
use Plugin\Cms\Application\ContentQueries;
use Plugin\Cms\Application\PolicyVersions;
use Plugin\Cms\CmsServiceProvider;
use Plugin\Cms\Infrastructure\ContentPresenter;
use Plugin\Cms\Infrastructure\PublishSchedule;
use Plugin\Cms\Persistence\Category;
use Plugin\Cms\Persistence\Content;
use Plugin\Cms\Persistence\Post;

/**
 * Storefront: trang nội dung (/trang/{slug}), tin tức (/tin-tuc, /tin-tuc/{slug}) và Storefront API cho headless.
 * Bản nháp chỉ xem được qua link ký từ Admin (noindex).
 */
final class StorefrontController
{
    private const int PER_PAGE = 12;

    public function __construct(private readonly ContentPresenter $presenter, private readonly PageSeo $seo, private readonly PublishSchedule $schedule, private readonly ContentQueries $contents, private readonly PolicyVersions $policies) {}

    public function page(Request $request, string $slug): View|RedirectResponse
    {
        $page = $this->visible($this->contents->page($slug, App::getLocale()), $request);
        if (($moved = $this->localize('storefront.p.vani-cms.page', $page, $slug, $request)) !== null) {
            return $moved;
        }

        return view('vani-cms::pages.page', ['page' => $this->presenter->page($page), 'preview' => ! $page->isPublic()]);
    }

    /** Đúng nội dung một phiên bản chính sách: form mở tài khoản mở trang này. Bản đang hiện ở /trang/{slug} mới là bản để index. */
    public function policy(string $slug, int $number): View
    {
        $policy = $this->publishedPolicy($slug, $number);
        $this->seo->alternates($policy['urls'], array_keys($policy['urls']));
        $this->seo->noindex();

        return view('vani-cms::pages.policy', ['policy' => $policy]);
    }

    public function apiPolicy(string $slug, int $number): JsonResponse
    {
        return response()->json(['data' => $this->publishedPolicy($slug, $number)]);
    }

    public function blog(): View
    {
        return $this->listing(null);
    }

    /**
     * /tin-tuc/{slug}: chuyên mục (1.4.0) hoặc bài viết — slug không trùng giữa hai loại (kiểm khi lưu).
     */
    public function post(Request $request, string $slug): View|RedirectResponse
    {
        $category = $this->contents->category($slug, App::getLocale());
        if ($category !== null) {
            return $this->localize('storefront.p.vani-cms.post', $category, $slug, $request) ?? $this->listing($category);
        }

        $post = $this->visible($this->contents->post($slug, App::getLocale()), $request);
        if (($moved = $this->localize('storefront.p.vani-cms.post', $post, $slug, $request)) !== null) {
            return $moved;
        }

        return view('vani-cms::pages.post', ['post' => $this->presenter->post($post), 'preview' => ! $post->isPublic()]);
    }

    public function apiPage(string $slug): JsonResponse
    {
        $page = $this->contents->publishedPage($slug, App::getLocale()) ?? abort(404);

        return response()->json(['data' => $this->presenter->page($page)]);
    }

    public function apiPosts(Request $request): JsonResponse
    {
        $category = $request->filled('category') ? $this->contents->category((string) $request->query('category'), App::getLocale()) ?? abort(404) : null;
        $posts = $this->contents->publishedPosts($category, App::getLocale(), min(50, max(1, (int) $request->query('per_page', self::PER_PAGE))));

        return response()->json([
            'data' => $this->presenter->postSummaries($posts->getCollection()->all()),
            'meta' => ['page' => $posts->currentPage(), 'per_page' => $posts->perPage(), 'total' => $posts->total()],
        ]);
    }

    public function apiCategories(): JsonResponse
    {
        return response()->json(['data' => $this->contents->categories()->map(fn (Category $category): array => $this->presenter->apiCategory($category))->all()]);
    }

    public function apiPost(string $slug): JsonResponse
    {
        $post = $this->contents->publishedPost($slug, App::getLocale()) ?? abort(404);

        return response()->json(['data' => $this->presenter->post($post)]);
    }

    /**
     * @return array{slug: string, title: string, html: string, url: string, version: int, published_at: string|null, latest_url: string|null, urls: array<string, string>}
     */
    private function publishedPolicy(string $slug, int $number): array
    {
        app(PageCacheTags::class)->add(CmsServiceProvider::TAG_POLICIES);

        return $this->policies->document($number, $slug, App::getLocale()) ?? abort(404);
    }

    private function listing(?Category $category): View
    {
        $this->schedule->limitPageCache(Post::class);
        $posts = $this->contents->publishedPosts($category, App::getLocale(), self::PER_PAGE)->withQueryString();

        return view('vani-cms::pages.blog', [
            'posts' => $this->presenter->postSummaries($posts->getCollection()->all()),
            'paginator' => $posts,
            'category' => $category === null ? null : $this->presenter->category($category),
            'categories' => $this->contents->categoriesWithPosts(App::getLocale())->map(fn (Category $item): array => $this->presenter->category($item))->all(),
        ]);
    }

    /**
     * @template T of Content
     *
     * @param  T|null  $item
     * @return T
     */
    private function visible(?Content $item, Request $request): Content
    {
        abort_if($item === null || (! $item->isPublic() && ! $request->hasValidSignature()), 404);

        return $item;
    }

    /**
     * Khai báo URL của từng ngôn ngữ; bản chưa dịch hiện nội dung mặc định với `noindex` (ADR-038 §5). Mở bằng đường dẫn gốc
     * trong khi bản dịch có đường dẫn riêng → 301.
     */
    private function localize(string $route, Content|Category $item, string $slug, Request $request): ?RedirectResponse
    {
        $locale = App::getLocale();
        if ($item->slugIn($locale) !== $slug) {
            return redirect()->to(LocalizedUrls::route($route, ['slug' => $item->slugIn($locale)] + $request->query(), $locale), 301);
        }
        $urls = [];
        foreach ($item->slugs() as $supported => $translatedSlug) {
            $urls[$supported] = LocalizedUrls::route($route, $translatedSlug, $supported);
        }
        $this->seo->alternates($urls, $item->translatedLocales());

        return null;
    }
}
