{{-- Tầng con của một mục cấp 2: JS điền tên và danh sách khi mở, ẩn tầng gốc; trượt nhẹ từ phải. --}}
<div class="flex min-h-0 flex-1 flex-col motion-safe:transition motion-safe:duration-200 motion-safe:starting:translate-x-8 motion-safe:starting:opacity-0" data-cnav-sub hidden>
    <h3 class="shrink-0 border-b border-border px-2">
        <button type="button" class="flex min-h-13 w-full items-center gap-2 text-left text-xl font-semibold text-primary [-webkit-tap-highlight-color:transparent] active:opacity-70 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary" data-cnav-back>
            <i data-lucide="chevron-left" class="size-6 shrink-0 stroke-[1.5]" aria-hidden="true"></i>
            <span class="sr-only">{{ __('theme::layout.back_to_menu') }}:</span>
            <span class="min-w-0 truncate" data-cnav-sub-name></span>
        </button>
    </h3>
    <ul class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 pb-[calc(env(safe-area-inset-bottom)+1rem)]" data-cnav-sub-list></ul>
</div>
