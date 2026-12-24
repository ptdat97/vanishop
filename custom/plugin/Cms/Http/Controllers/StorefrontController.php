<?php

declare(strict_types=1);

namespace Plugin\Cms\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Contracts\PageSeo;
use Plugin\Cms\Infrastructure\ContentPresenter;
use Plugin\Cms\Infrastructure\PublishSchedule;
use Plugin\Cms\Persistence\Category;
use Plugin\Cms\Persistence\Content;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\Post;

/**
 * Storefront: trang nội dung (/trang/{slug}), tin tức (/tin-tuc, /tin-tuc/{slug}) và Storefront API cho headless.
 * Bản nháp chỉ xem được qua link ký từ Admin (noindex).
 */
final class StorefrontController
{
    private const int PER_PAGE = 12;

    public function __construct(private readonly ContentPresenter $presenter, private readonly PageSeo $seo, private readonly PublishSchedule $schedule) {}

    public function page(Request $request, string $slug): View|RedirectResponse
    {
        $page = $this->visible(Page::query(), $request, $slug);
        if (($moved = $this->localize('storefront.p.vani-cms.page', $page, $slug, $request)) !== null) {
            return $moved;
        }

        return view('vani-cms::pages.page', ['page' => $this->presenter->page($page), 'preview' => ! $page->isPublic()]);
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
        $category = Category::findBySlug(Category::query(), $slug, App::getLocale());
        if ($category !== null) {
            return $this->localize('storefront.p.vani-cms.post', $category, $slug, $request) ?? $this->listing($category);
        }

        $post = $this->visible(Post::query()->withTexts(App::getLocale()), $request, $slug);
        if (($moved = $this->localize('storefront.p.vani-cms.post', $post, $slug, $request)) !== null) {
            return $moved;
        }

        return view('vani-cms::pages.post', ['post' => $this->presenter->post($post), 'preview' => ! $post->isPublic()]);
    }

    public function apiPage(string $slug): JsonResponse
    {
        $page = Page::findBySlug(Page::query()->published(), $slug, App::getLocale()) ?? abort(404);

        return response()->json(['data' => $this->presenter->page($page)]);
    }

    public function apiPosts(Request $request): JsonResponse
    {
        $category = $request->filled('category') ? Category::findBySlug(Category::query(), (string) $request->query('category'), App::getLocale()) ?? abort(404) : null;
        $posts = Post::query()->published()->withTexts(App::getLocale())->when($category !== null, fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->where('category_id', $category->id))
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(min(50, max(1, (int) $request->query('per_page', self::PER_PAGE))));

        return response()->json([
            'data' => $this->presenter->postSummaries($posts->getCollection()->all()),
            'meta' => ['page' => $posts->currentPage(), 'per_page' => $posts->perPage(), 'total' => $posts->total()],
        ]);
    }

    public function apiCategories(): JsonResponse
    {
        return response()->json(['data' => Category::query()->withTexts(App::getLocale())->orderBy('sort_order')->orderBy('name')->get()->map(fn (Category $category): array => $this->presenter->category($category))->all()]);
    }

    public function apiPost(string $slug): JsonResponse
    {
        $post = Post::findBySlug(Post::query()->published()->withTexts(App::getLocale()), $slug, App::getLocale()) ?? abort(404);

        return response()->json(['data' => $this->presenter->post($post)]);
    }

    private function listing(?Category $category): View
    {
        $this->schedule->limitPageCache(Post::class);
        $posts = Post::query()->published()->withTexts(App::getLocale())->when($category !== null, fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->where('category_id', $category->id))
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();

        return view('vani-cms::pages.blog', [
            'posts' => $this->presenter->postSummaries($posts->getCollection()->all()),
            'paginator' => $posts,
            'category' => $category === null ? null : $this->presenter->category($category),
            'categories' => Category::query()->whereHas('posts', fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->published())->withTexts(App::getLocale())->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (Category $item): array => $this->presenter->category($item))->all(),
        ]);
    }

    /**
     * @template T of Content
     *
     * @param  Builder<T>  $query
     * @return T
     */
    private function visible(Builder $query, Request $request, string $slug): Content
    {
        $item = $query->getModel()::findBySlug($query, $slug, App::getLocale());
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
        foreach (StoreLocale::supported() as $supported) {
            $urls[$supported] = LocalizedUrls::route($route, $item->slugIn($supported), $supported);
        }
        $this->seo->alternates($urls, $item->translatedLocales());

        return null;
    }
}
