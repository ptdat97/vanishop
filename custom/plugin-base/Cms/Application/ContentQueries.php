<?php

declare(strict_types=1);

namespace Plugin\Cms\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Plugin\Cms\Persistence\Category;
use Plugin\Cms\Persistence\Content;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\Post;

/** Truy vấn đọc của trang, bài viết, chuyên mục cho storefront và Admin — controller không tự truy vấn (R9). */
final class ContentQueries
{
    /** Kể cả bản nháp: nơi gọi tự kiểm `isPublic()` hoặc link ký. */
    public function page(string $slug, string $locale): ?Page
    {
        return Page::findBySlug(Page::query(), $slug, $locale);
    }

    public function publishedPage(string $slug, string $locale): ?Page
    {
        return Page::findBySlug(Page::query()->published(), $slug, $locale);
    }

    /** Kể cả bản nháp: nơi gọi tự kiểm `isPublic()` hoặc link ký. */
    public function post(string $slug, string $locale): ?Post
    {
        return Post::findBySlug(Post::query()->withTexts($locale), $slug, $locale);
    }

    public function publishedPost(string $slug, string $locale): ?Post
    {
        return Post::findBySlug(Post::query()->published()->withTexts($locale), $slug, $locale);
    }

    /**
     * Bài đã đăng, mới nhất trước.
     *
     * @return LengthAwarePaginator<int, Post>
     */
    public function publishedPosts(?Category $category, string $locale, int $perPage): LengthAwarePaginator
    {
        return Post::query()->published()->withTexts($locale)->when($category !== null, fn (Builder $query) => $query->where('category_id', $category->id))
            ->orderByDesc('published_at')->orderByDesc('id')->paginate($perPage);
    }

    public function category(string $slug, string $locale): ?Category
    {
        return Category::findBySlug(Category::query(), $slug, $locale);
    }

    /**
     * @return Collection<int, Category>
     */
    public function categories(): Collection
    {
        return Category::query()->with('translations')->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * Chuyên mục có ít nhất một bài đã đăng.
     *
     * @return Collection<int, Category>
     */
    public function categoriesWithPosts(string $locale): Collection
    {
        return Category::query()->whereHas('posts', fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->published())->withTexts($locale)->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Category>
     */
    public function categoriesWithCounts(): Collection
    {
        return Category::query()->with('translations')->withCount('posts')->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    public function categoryOptions(): array
    {
        return array_values(Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])->map(fn (Category $category): array => ['value' => $category->id, 'label' => $category->name])->all());
    }

    public function categoryLimitReached(): bool
    {
        return Category::query()->count() >= Category::MAX;
    }

    /** /tin-tuc/{slug} dùng chung cho chuyên mục và bài viết. */
    public function categoryUsesSlug(string $slug): bool
    {
        return Category::query()->where('slug', $slug)->exists();
    }

    public function postUsesSlug(string $slug): bool
    {
        return Post::query()->where('slug', $slug)->exists();
    }

    /**
     * Danh sách Admin của trang (`pages`) hoặc bài viết (`posts`).
     *
     * @return LengthAwarePaginator<int, covariant Content>
     */
    public function search(string $kind, string $search, int $perPage): LengthAwarePaginator
    {
        return ($kind === 'pages' ? Page::query() : Post::query())
            ->when($search !== '', fn (Builder $query) => $query->where('title', 'like', '%'.$search.'%'))
            ->orderByDesc($kind === 'posts' ? 'published_at' : 'updated_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
    }

    public function findOrFail(string $kind, int $id): Page|Post
    {
        return $kind === 'pages' ? Page::query()->findOrFail($id) : Post::query()->findOrFail($id);
    }
}
