<?php

declare(strict_types=1);

namespace Plugin\Cms\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Shared\Contracts\RichText;
use Plugin\Cms\Infrastructure\ContentTranslations;
use Plugin\Cms\Persistence\Category;
use Plugin\Cms\Persistence\Post;

/**
 * Admin → Nội dung → Chuyên mục (1.4.0, reference-parity §3.17-1): một cấp; slug không trùng bài viết (cùng /tin-tuc/…).
 * Xoá chuyên mục: bài viết của nó thành "không chuyên mục".
 */
final class CategoryController
{
    public function __construct(private readonly MediaDirectory $media, private readonly ContentTranslations $translations) {}

    public function index(): Response
    {
        Gate::authorize('cms.view');

        return Inertia::render('Cms::Categories/Index', [
            'categories' => Category::query()->with('translations')->withCount('posts')->orderBy('sort_order')->orderBy('name')->get()->map(fn (Category $category): array => [
                'id' => $category->id, 'slug' => $category->slug, 'name' => $category->name, 'description' => $category->description,
                'meta_title' => $category->meta_title, 'meta_description' => $category->meta_description,
                'sort_order' => $category->sort_order, 'posts_count' => $category->posts_count,
                'translations' => $this->translations->forForm($category),
            ])->all(),
            'translations' => $this->translations->forForm(null),
            'urls' => [
                'index' => route('admin.plugins.vani-cms.categories.index'),
            ],
            'can' => ['manage' => Gate::allows('cms.manage')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('cms.manage');
        if (Category::query()->count() >= Category::MAX) {
            throw ValidationException::withMessages(['name' => __('vani-cms::texts.category_controller.most').Category::MAX.__('vani-cms::texts.category_controller.categories')]);
        }
        $data = $this->validated($request, null);
        DB::transaction(fn () => $this->save(new Category, $data));

        return back()->with('success', __('vani-cms::texts.category_controller.category_saved'));
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        Gate::authorize('cms.manage');
        $data = $this->validated($request, $category);
        DB::transaction(fn () => $this->save($category, $data));

        return back()->with('success', __('vani-cms::texts.category_controller.category_saved'));
    }

    public function destroy(Category $category): RedirectResponse
    {
        Gate::authorize('cms.manage');
        DB::transaction(function () use ($category): void {
            Post::query()->where('category_id', $category->id)->update(['category_id' => null]);
            $this->media->releaseUsages('vani.cms.category', $category->id);
            $category->delete();
        });

        return back()->with('success', __('vani-cms::texts.category_controller.category_deleted'));
    }

    /** @param array<string, mixed> $data */
    private function save(Category $category, array $data): void
    {
        $translations = $data['translations'];
        unset($data['translations']);
        $category->fill($data)->save();
        $bodies = [$category->description ?? '', ...$this->translations->save($category, $translations)];
        $this->media->syncUsages('vani.cms.category', $category->id, 'rich-text', array_values(array_unique(array_merge(...array_map(RichText::mediaIds(...), $bodies)))));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Category $category): array
    {
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('plg_cms_categories', 'slug')->ignore($category?->id)],
            'description' => RichText::rules(500),
            'meta_title' => ['nullable', 'string', 'max:200'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            ...$this->translations->rules($category ?? new Category),
        ]);
        if (Post::query()->where('slug', $data['slug'])->exists()) {
            throw ValidationException::withMessages(['slug' => __('vani-cms::texts.category_controller.path_already_belongs_post')]);
        }

        if (isset($data['description'])) {
            $data['description'] = RichText::sanitize($data['description']);
            validator($data, ['description' => RichText::rules(500)])->validate();
        }

        return [...$data, 'translations' => $this->translations->validated($category ?? new Category, $data), 'sort_order' => (int) ($data['sort_order'] ?? 0)];
    }
}
