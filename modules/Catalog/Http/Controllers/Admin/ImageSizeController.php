<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Application\Media\ImageCache;
use Modules\Catalog\Application\Media\ImageSizes;
use Modules\Catalog\Contracts\Data\ImageSize;
use Modules\Identity\Contracts\AuditLogger;

/**
 * Admin → Thư viện ảnh → Kích thước ảnh (0.3.87): bề rộng chung, tỉ lệ ảnh sản phẩm (mặc định 2:3), chất lượng, và kích
 * thước có tên của plugin (ghi đè rộng/cao/cắt khung). Đổi kích thước đổi luôn URL ảnh (kích thước nằm trong tên file);
 * bản cũ nằm lại trên đĩa đến khi "Xoá cache ảnh".
 */
final class ImageSizeController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(ImageSizes $sizes): Response
    {
        Gate::authorize('media.view');

        return Inertia::render('Catalog::Media/Sizes', [
            'widths' => $sizes->widths(),
            'productWidths' => $sizes->productWidthOverrides(),
            'productRatio' => $sizes->ratioCode(),
            'ratios' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => __($label)], array_keys(ImageSizes::RATIOS), ImageSizes::RATIOS),
            'quality' => $sizes->quality(),
            'productSizes' => array_map(fn (ImageSize $size): array => $size->toArray(), $sizes->responsive(ImageSizes::PRODUCT)),
            'named' => $sizes->catalog(),
            'customSizes' => $sizes->customSizes(),
            'limits' => ['min' => ImageSize::MIN, 'max' => ImageSize::MAX, 'widths' => ImageSizes::MAX_WIDTHS, 'customSizes' => ImageSizes::MAX_CUSTOM_SIZES],
            'urls' => ['save' => route('admin.media.sizes.update'), 'flush' => route('admin.media.sizes.flush'), 'library' => route('admin.media.index')],
            'canManage' => Gate::allows('media.manage'),
        ]);
    }

    public function update(Request $request, ImageSizes $sizes): RedirectResponse
    {
        Gate::authorize('media.manage');
        $range = 'between:'.ImageSize::MIN.','.ImageSize::MAX;
        $data = $request->validate([
            'widths' => ['required', 'array', 'min:1', 'max:'.ImageSizes::MAX_WIDTHS],
            'widths.*' => ['required', 'integer', $range],
            'product_widths' => ['nullable', 'array', 'list', 'min:1', 'max:'.ImageSizes::MAX_WIDTHS],
            'product_widths.*' => ['required', 'integer', $range],
            'product_ratio' => ['required', 'string', 'in:'.implode(',', array_keys(ImageSizes::RATIOS))],
            'quality' => ['required', 'integer', 'between:30,100'],
            'overrides' => ['nullable', 'array'],
            'overrides.*' => ['nullable', 'array'],
            'overrides.*.width' => ['required_with:overrides.*', 'integer', $range],
            'overrides.*.height' => ['nullable', 'integer', $range],
            'overrides.*.crop' => ['boolean'],
            'custom_sizes' => ['sometimes', 'array', 'list', 'max:'.ImageSizes::MAX_CUSTOM_SIZES],
            'custom_sizes.*' => ['required', 'array:code,label,width,height,crop'],
            'custom_sizes.*.code' => ['required', 'string', 'regex:/\A[a-z0-9][a-z0-9-]{0,47}\z/', 'distinct'],
            'custom_sizes.*.label' => ['required', 'string', 'max:100'],
            'custom_sizes.*.width' => ['required', 'integer', $range],
            'custom_sizes.*.height' => ['nullable', 'integer', $range],
            'custom_sizes.*.crop' => ['required', 'boolean'],
        ]);
        $sizes->save($data);
        $this->audit->record('media.sizes.updated', 'settings', null, [
            'widths' => $sizes->widths(), 'product_widths' => $sizes->productWidthOverrides(),
            'product_ratio' => $sizes->ratioCode(), 'quality' => $sizes->quality(),
            'custom_sizes' => $sizes->customSizes(),
        ]);

        return back()->with('success', __('catalog::texts.image_size_controller.image_sizes_saved_new_images'));
    }

    public function flush(ImageCache $cache): RedirectResponse
    {
        Gate::authorize('media.manage');
        $cache->flush();
        $this->audit->record('media.cache.flushed', 'settings', null, []);

        return back()->with('success', __('catalog::texts.image_size_controller.image_cache_cleared_thumbnails_regenerated'));
    }
}
