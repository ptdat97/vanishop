{{-- Ngăn "Thêm nhanh" (js/quick-add.js): biểu mẫu mua lấy từ trang sản phẩm khi khách bấm nút trên thẻ. --}}
<x-theme::drawer id="vani-quick-add" :title="__('theme::product.quick_add')">
    <div class="group/quick min-h-0 flex-1 overflow-y-auto p-5 sm:p-6" data-quick-add-body aria-live="polite">
        <div class="hidden animate-pulse gap-4 group-aria-busy/quick:flex" aria-hidden="true">
            <span class="aspect-[3/4] w-28 rounded-[var(--radius-theme)] bg-subtle"></span>
            <span class="h-24 flex-1 rounded-[var(--radius-theme)] bg-subtle"></span>
        </div>
        <div data-quick-add-content data-vani-product-scope></div>
    </div>
</x-theme::drawer>
<template id="vani-quick-add-template">
    <div class="flex gap-4">
        <div class="aspect-[3/4] w-28 shrink-0 overflow-hidden rounded-[var(--radius-theme)] bg-subtle" data-product-gallery data-quick-add-media>
            <img src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" alt="" width="336" height="448" class="h-full w-full object-cover">
        </div>
        <div class="min-w-0 wrap-anywhere">
            <p class="text-base leading-snug" data-quick-add-name></p>
            <p class="mt-2 text-base tabular-nums" aria-live="polite" data-product-price></p>
            <a class="vani-text-link mt-1" data-quick-add-link>{{ __('theme::product.view_details') }}</a>
        </div>
    </div>
    <div data-quick-add-form></div>
</template>
