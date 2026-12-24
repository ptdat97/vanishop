<?php

declare(strict_types=1);

namespace Plugin\Cms\Http\Controllers\Admin;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Data\ProductFilters;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;
use Plugin\Cms\Infrastructure\CmsMedia;
use Plugin\Cms\Infrastructure\ContentTranslations;
use Plugin\Cms\Infrastructure\Markdown;
use Plugin\Cms\Persistence\Category;
use Plugin\Cms\Persistence\Content;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\Post;

/**
 * Admin → Nội dung: trang (`pages`) và bài viết (`posts`) dùng chung màn hình, phân biệt bằng `kind` của route.
 */
final class ContentController
{
    // Tham số route truyền theo vị trí: tham số URI (`id`) đứng trước giá trị mặc định (`kind`).

    public function __construct(
        private readonly CmsMedia $covers,
        private readonly MediaDirectory $media,
        private readonly Markdown $markdown,
        private readonly CatalogReader $catalog,
        private readonly ContentTranslations $translations,
    ) {}

    public function index(Request $request, string $kind): Response
    {
        Gate::authorize('cms.view');
        $perPage = ListPage::perPage($request);
        $search = trim((string) $request->query('q', ''));
        $items = $this->model($kind)->newQuery()
            ->when($search !== '', fn (Builder $query) => $query->where('title', 'like', '%'.$search.'%'))
            ->orderByDesc($kind === 'posts' ? 'published_at' : 'updated_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();

        return Inertia::render('Cms::Content/Index', [
            'kind' => $kind,
            'search' => $search,
            'items' => $items->through(fn (Content $item): array => [
                'id' => $item->id, 'title' => $item->title, 'slug' => $item->slug, 'status' => $this->status($item),
                'published_at' => StoreClock::format($item->published_at),
                'updated_at' => StoreClock::format($item->updated_at),
                'url' => $item->isPublic() ? $this->publicUrl($kind, $item->slug) : null,
            ])->items(),
            'pagination' => ListPage::props($items),
            'can' => ['manage' => Gate::allows('cms.manage')],
            'urls' => $this->urls($kind),
        ]);
    }

    public function create(string $kind): Response
    {
        Gate::authorize('cms.manage');

        return $this->form($kind, null);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        Gate::authorize('cms.manage');
        $item = $this->model($kind)->newInstance();
        $this->fill($item, $request, $kind);

        return redirect()->route("admin.plugins.vani-cms.{$kind}.edit", $item->id)->with('success', __('vani-cms::texts.content_controller.saved'));
    }

    public function edit(int $id, string $kind): Response
    {
        Gate::authorize('cms.view');

        return $this->form($kind, $this->find($kind, $id));
    }

    public function update(Request $request, int $id, string $kind): RedirectResponse
    {
        Gate::authorize('cms.manage');
        $this->fill($this->find($kind, $id), $request, $kind);

        return back()->with('success', __('vani-cms::texts.content_controller.saved'));
    }

    public function destroy(int $id, string $kind): RedirectResponse
    {
        Gate::authorize('cms.manage');
        $item = $this->find($kind, $id);
        DB::transaction(function () use ($item, $kind): void {
            $item->delete();
            $this->media->releaseUsages($this->ownerType($kind), $item->id);
        });

        return redirect()->route("admin.plugins.vani-cms.{$kind}.index")->with('success', __('vani-cms::texts.content_controller.deleted'));
    }

    /** Xem trước Markdown đã render (cùng bộ render với storefront). */
    public function preview(Request $request): JsonResponse
    {
        Gate::authorize('cms.view');
        $data = $request->validate(['body' => RichText::rules(200000)]);

        return response()->json(['html' => $this->markdown->html((string) ($data['body'] ?? ''))]);
    }

    private function form(string $kind, Page|Post|null $item): Response
    {
        return Inertia::render('Cms::Content/Form', [
            'kind' => $kind,
            'translations' => $this->translations->forForm($item),
            'item' => $item === null ? null : [
                'id' => $item->id, 'title' => $item->title, 'slug' => $item->slug, 'body' => $item->body,
                'body_html' => RichText::sanitize($this->markdown->html($item->body)),
                'meta_title' => $item->meta_title, 'meta_description' => $item->meta_description, 'status' => $item->status,
                'published_at' => StoreClock::toInput($item->published_at),
                'excerpt' => $item instanceof Post ? $item->excerpt : null,
                'cover_media_id' => $item instanceof Post ? $item->cover_media_id : null,
                'cover_mobile_media_id' => $item instanceof Post ? $item->cover_mobile_media_id : null,
                'cover_url' => $item instanceof Post ? $this->covers->coverUrl($item, 800) : null,
                'category_id' => $item instanceof Post ? $item->category_id : null,
                // Sản phẩm gắn bài (1.4.0): id + tên để hiện danh sách đã chọn (mẫu ẩn vẫn liệt kê, có ghi chú).
                'products' => $item instanceof Post ? $this->productOptions(array_map('intval', (array) $item->product_ids)) : [],
                'show_in_header' => $item instanceof Page && $item->show_in_header,
                'show_in_footer' => $item instanceof Page && $item->show_in_footer,
                'sort_order' => $item instanceof Page ? $item->sort_order : 0,
                'public_url' => $item->isPublic() ? $this->publicUrl($kind, $item->slug) : null,
                // Xem trước bản nháp trên storefront: link ký, hết hạn sau 30 phút.
                'preview_url' => URL::temporarySignedRoute($kind === 'pages' ? 'storefront.p.vani-cms.page' : 'storefront.p.vani-cms.post', now()->addMinutes(30), ['slug' => $item->slug]),
            ],
            'can' => ['manage' => Gate::allows('cms.manage')],
            'urls' => [...$this->urls($kind), 'item' => $item === null ? null : route("admin.plugins.vani-cms.{$kind}.update", $item->id)],
            'categories' => $kind === 'posts' ? Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])->map(fn (Category $category): array => ['value' => $category->id, 'label' => $category->name])->all() : [],
        ]);
    }

    /**
     * Tìm sản phẩm để gắn vào bài (đang hiển thị trên storefront).
     */
    public function products(Request $request): JsonResponse
    {
        Gate::authorize('cms.view');
        $query = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));
        $items = $this->catalog->searchProducts(new ProductFilters(now: now()->getTimestamp(), text: $query, perPage: 20), StoreLocale::default())['items'];

        return response()->json(['data' => array_map(fn (array $item): array => ['id' => (int) $item['id'], 'name' => (string) $item['name'], 'code' => (string) ($item['product_code'] ?? '')], $items)]);
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id: int, name: string, visible: bool}>
     */
    private function productOptions(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $visible = collect($this->catalog->productsByIds($ids, StoreLocale::default(), now()->getTimestamp()))->keyBy('id');

        return array_map(fn (int $id): array => ['id' => $id, 'name' => (string) ($visible[$id]['name'] ?? "#{$id}"), 'visible' => $visible->has($id)], $ids);
    }

    /**
     * @return array<string, string>
     */
    private function urls(string $kind): array
    {
        return [
            'pages' => route('admin.plugins.vani-cms.pages.index'), 'posts' => route('admin.plugins.vani-cms.posts.index'),
            'index' => route("admin.plugins.vani-cms.{$kind}.index"), 'create' => route("admin.plugins.vani-cms.{$kind}.create"),
            'store' => route("admin.plugins.vani-cms.{$kind}.store"),
            'preview' => route('admin.plugins.vani-cms.preview'),
            'categories' => route('admin.plugins.vani-cms.categories.index'),
            'products' => route('admin.plugins.vani-cms.products'),
        ];
    }

    private function fill(Page|Post $item, Request $request, string $kind): void
    {
        $table = $item->getTable();
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('title')))]);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique($table, 'slug')->ignore($item->id)],
            'body' => RichText::rules(200000, required: true),
            'meta_title' => ['nullable', 'string', 'max:200'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'status' => ['required', Rule::in([Content::DRAFT, Content::PUBLISHED])],
            'published_at' => ['nullable', 'date'],
            ...$this->translations->rules($item),
            ...($kind === 'posts'
                ? [
                    'excerpt' => ['nullable', 'string', 'max:500'], 'cover_media_id' => ['nullable', 'integer', 'required_with:cover_mobile_media_id'],
                    'cover_mobile_media_id' => ['nullable', 'integer', 'min:1'], 'remove_cover' => ['boolean'],
                    'category_id' => ['nullable', 'integer', Rule::exists('plg_cms_categories', 'id')],
                    'product_ids' => ['nullable', 'array', 'max:'.Post::MAX_PRODUCTS], 'product_ids.*' => ['integer', 'min:1', 'distinct'],
                ]
                : ['show_in_header' => ['boolean'], 'show_in_footer' => ['boolean'], 'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535']]),
        ]);

        // /tin-tuc/{slug} dùng chung cho chuyên mục và bài viết (1.4.0).
        if ($kind === 'posts' && Category::query()->where('slug', $data['slug'])->exists()) {
            throw ValidationException::withMessages(['slug' => __('vani-cms::texts.content_controller.path_already_belongs_category')]);
        }
        $translations = $this->translations->validated($item, $data);
        unset($data['translations']);
        if ($kind === 'posts') {
            $data['product_ids'] = array_values(array_map('intval', $data['product_ids'] ?? [])) ?: null;
        }
        $cover = isset($data['cover_media_id']) ? (int) $data['cover_media_id'] : null;
        $mobile = isset($data['cover_mobile_media_id']) ? (int) $data['cover_mobile_media_id'] : null;
        $covers = $this->media->find(array_values(array_filter([$cover, $mobile])));
        if ($mobile !== null && ! str_starts_with($covers[$mobile]->mimeType ?? '', 'image/')) {
            throw ValidationException::withMessages(['cover_mobile_media_id' => __('storefront::texts.page_blocks.choose_image')]);
        }
        if ($mobile !== null && ! str_starts_with($covers[$cover]->mimeType ?? '', 'image/')) {
            throw ValidationException::withMessages(['cover_media_id' => __('storefront::texts.page_blocks.choose_image')]);
        }
        $removeCover = (bool) ($data['remove_cover'] ?? false);
        unset($data['cover_media_id'], $data['remove_cover']);
        if ($cover !== null && ! isset($covers[$cover])) {
            throw ValidationException::withMessages(['cover_media_id' => __('vani-cms::texts.content_controller.cover_image_no_longer_media')]);
        }

        // Giờ nhập theo giờ VN; đăng mà không chọn giờ → đăng ngay (giữ giờ đăng cũ nếu đã có).
        $publishedAt = isset($data['published_at']) ? StoreClock::fromInput($data['published_at']) : null;
        if ($data['status'] === Content::PUBLISHED && $publishedAt === null) {
            $publishedAt = $item->published_at ?? now();
        }

        $data['body'] = Markdown::stored($data['body']);
        if (trim($data['body']) === '') {
            throw ValidationException::withMessages(['body' => __('validation.required', ['attribute' => __('vani-cms::admin.content_form.rich_content')])]);
        }
        $item->fill([...$data, 'published_at' => $publishedAt, ...($kind === 'posts' ? [
            'cover_media_id' => $removeCover ? null : $cover,
            'cover_mobile_media_id' => $removeCover ? null : $mobile,
        ] : []), ...($kind === 'pages' ? [
            'show_in_header' => $request->boolean('show_in_header'), 'show_in_footer' => $request->boolean('show_in_footer'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ] : [])]);
        DB::transaction(function () use ($item, $kind, $translations): void {
            $item->save();
            $bodies = [$item->body, ...$this->translations->save($item, $translations)];
            // Ảnh đang dùng (bìa + chèn trong bài) → Thư viện ảnh không cho xoá.
            $this->media->syncUsages($this->ownerType($kind), $item->id, 'body', array_values(array_unique(array_merge(...array_map(Markdown::mediaIds(...), $bodies)))));
            if ($item instanceof Post) {
                $this->media->syncUsages(CmsMedia::POST, $item->id, 'cover', array_values(array_filter([$item->cover_media_id, $item->cover_mobile_media_id])));
            }
        });
    }

    private function ownerType(string $kind): string
    {
        return $kind === 'pages' ? CmsMedia::PAGE : CmsMedia::POST;
    }

    private function status(Content $item): string
    {
        return match (true) {
            $item->status === Content::DRAFT => 'draft',
            $item->isPublic() => 'published',
            default => 'scheduled',
        };
    }

    private function publicUrl(string $kind, string $slug): string
    {
        return route($kind === 'pages' ? 'storefront.p.vani-cms.page' : 'storefront.p.vani-cms.post', $slug);
    }

    private function model(string $kind): Page|Post
    {
        return $kind === 'pages' ? new Page : new Post;
    }

    private function find(string $kind, int $id): Page|Post
    {
        return $this->model($kind)->newQuery()->findOrFail($id);
    }
}
