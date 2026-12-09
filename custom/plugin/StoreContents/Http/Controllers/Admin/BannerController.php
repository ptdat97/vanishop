<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\StoreLocale;
use Plugin\StoreContents\Infrastructure\ExtraContent;
use Plugin\StoreContents\Persistence\Banner;

/**
 * Admin → Nội dung → Nội dung bổ sung: banner đầu trang danh mục / thương hiệu / bộ sưu tập. Mỗi đối tượng một banner;
 * ảnh desktop/mobile chọn từ Thư viện ảnh. Cùng bản ghi với phần form banner trên form đối tượng.
 */
final class BannerController
{
    public function __construct(
        private readonly ExtraContent $content,
        private readonly MediaDirectory $media,
        private readonly CatalogLookup $catalog,
    ) {}

    public function index(): Response
    {
        Gate::authorize('store_contents.view');
        $banners = Banner::query()->orderByDesc('id')->get();
        $thumbs = $this->media->find(array_values(array_filter($banners->pluck('desktop_media_id')->all())));
        $labels = $this->subjectLabels($banners->all());

        return Inertia::render('StoreContents::Banners/Index', [
            'banners' => $banners->map(fn (Banner $banner): array => [
                'id' => $banner->id, 'subject_type' => $banner->subject_type,
                'subject' => $labels[$banner->subject_type][$banner->subject_id] ?? __('vani-store-contents::texts.banner_controller.subject_deleted', ['id' => $banner->subject_id]),
                'title' => $banner->text('title', StoreLocale::default(), StoreLocale::default()), 'active' => $banner->active,
                'thumb_url' => ($thumbs[$banner->desktop_media_id ?? 0] ?? null)?->urlFor(160),
            ])->all(),
            'urls' => ['index' => route('admin.plugins.vani-store-contents.banners.index'), 'create' => route('admin.plugins.vani-store-contents.banners.create')],
            'can' => ['manage' => Gate::allows('store_contents.manage')],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('store_contents.manage');

        return $this->form(null);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('store_contents.manage');
        $data = $this->validated($request);
        $banner = $this->content->saveBanner(null, (string) $data['subject_type'], (int) $data['subject_id'], $data);

        return redirect()->route('admin.plugins.vani-store-contents.banners.edit', $banner->id)->with('success', __('vani-store-contents::texts.banner_controller.banner_saved'));
    }

    public function edit(Banner $banner): Response
    {
        Gate::authorize('store_contents.view');

        return $this->form($banner);
    }

    public function update(Request $request, Banner $banner): RedirectResponse
    {
        Gate::authorize('store_contents.manage');
        $data = $this->validated($request);
        $this->content->saveBanner($banner, (string) $data['subject_type'], (int) $data['subject_id'], $data);

        return back()->with('success', __('vani-store-contents::texts.banner_controller.banner_saved'));
    }

    public function destroy(Banner $banner): RedirectResponse
    {
        Gate::authorize('store_contents.manage');
        $this->content->deleteBanner($banner);

        return redirect()->route('admin.plugins.vani-store-contents.banners.index')->with('success', __('vani-store-contents::texts.banner_controller.banner_deleted'));
    }

    public function subjects(Request $request): JsonResponse
    {
        Gate::authorize('store_contents.view');
        $data = $request->validate(['type' => ['required', 'string', 'in:category,brand,collection'], 'q' => ['nullable', 'string', 'max:100']]);
        $subjects = $this->catalog->search($data['type'], (string) ($data['q'] ?? ''), StoreLocale::default());

        return response()->json(['data' => array_map(fn (array $subject): array => [
            'value' => (string) $subject['id'],
            'label' => $subject['name'].($subject['visible'] ? '' : __('vani-store-contents::texts.banner_controller.hidden')),
        ], $subjects)]);
    }

    private function form(?Banner $banner): Response
    {
        $ids = $banner === null ? [] : array_values(array_filter([$banner->desktop_media_id, $banner->mobile_media_id]));
        $media = $ids === [] ? [] : $this->media->find($ids);
        $image = fn (?int $id): ?array => $id === null ? null : ['id' => $id, 'url' => ($media[$id] ?? null)?->urlFor(400)];
        $label = $banner === null ? null : ($this->subjectLabels([$banner])[$banner->subject_type][$banner->subject_id] ?? null);

        return Inertia::render('StoreContents::Banners/Form', [
            'banner' => $banner === null ? null : [
                'id' => $banner->id, 'subject_type' => $banner->subject_type, 'subject_id' => $banner->subject_id,
                'content' => (object) $this->content->bannerEditorContent($banner->content ?? []),
                'button_url' => $banner->button_url, 'active' => $banner->active,
                'desktop' => $image($banner->desktop_media_id), 'mobile' => $image($banner->mobile_media_id),
            ],
            'subjectLabel' => $label,
            'urls' => [
                'index' => route('admin.plugins.vani-store-contents.banners.index'),
                'subjects' => route('admin.plugins.vani-store-contents.banners.subjects'),
                'save' => $banner === null ? route('admin.plugins.vani-store-contents.banners.store') : route('admin.plugins.vani-store-contents.banners.update', $banner->id),
            ],
            'can' => ['manage' => Gate::allows('store_contents.manage')],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $rules = [
            'subject_type' => ['required', 'string', 'in:category,brand,collection'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'button_url' => ['nullable', 'string', 'max:500'],
            'desktop_media_id' => ['nullable', 'integer'],
            'mobile_media_id' => ['nullable', 'integer'],
            'active' => ['boolean'],
        ];
        foreach (StoreLocale::supported() as $locale) {
            $rules["content.{$locale}.title"] = ['nullable', 'string', 'max:160'];
            $rules["content.{$locale}.markdown"] = RichText::rules(1000);
            $rules["content.{$locale}.button_text"] = ['nullable', 'string', 'max:60'];
        }

        $data = $request->validate($rules) + ['content' => []];
        if ($this->catalog->visible((string) $data['subject_type'], [(int) $data['subject_id']], StoreLocale::default()) === []) {
            throw ValidationException::withMessages(['subject_id' => __('vani-store-contents::texts.banner_controller.subject_does_not_exist')]);
        }

        return $data;
    }

    /**
     * Tên đối tượng theo id cho từng loại.
     *
     * @param  list<Banner>  $banners
     * @return array<string, array<int, string>>
     */
    private function subjectLabels(array $banners): array
    {
        $labels = [];
        foreach (Banner::SUBJECT_TYPES as $kind) {
            $ids = array_values(array_unique(array_map(static fn (Banner $banner): int => $banner->subject_id, array_filter($banners, static fn (Banner $banner): bool => $banner->subject_type === $kind))));
            $labels[$kind] = array_map(static fn (array $item): string => $item['name'], $this->catalog->visible($kind, $ids, StoreLocale::default()));
        }

        return $labels;
    }
}
