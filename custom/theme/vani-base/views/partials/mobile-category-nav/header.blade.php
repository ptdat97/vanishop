{{--
    Thanh đầu một dòng: ô tìm kiếm + nút đóng. $id/$title do layout truyền khi include mobile-menu-content (drawer
    `header=false`). `autofocus` ở nút đóng: mở menu không nhảy vào ô tìm kiếm (bàn phím điện thoại che danh mục).
--}}
<div class="flex shrink-0 items-center gap-1 pt-[calc(env(safe-area-inset-top)+0.5rem)] pr-1 pl-4">
    <h2 id="{{ $id }}-title" class="sr-only">{{ $title }}</h2>
    <form action="{{ vani_route('storefront.search') }}" method="get" role="search" class="relative min-w-0 flex-1">
        <label for="vani-category-nav-q" class="sr-only">{{ __('theme::common.search') }}</label>
        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 size-4 stroke-[1.5] -translate-y-1/2 text-muted" aria-hidden="true"></i>
        {{-- 16px: iOS không phóng to khi focus. --}}
        <input id="vani-category-nav-q" name="q" type="search" enterkeyhint="search" placeholder="{{ __('theme::common.search_products') }}"
            class="h-11 w-full rounded-[var(--radius-theme)] border border-transparent bg-subtle pr-3 pl-9 text-base text-foreground placeholder:text-sm placeholder:text-muted focus:border-primary focus:bg-surface">
    </form>
    <button type="button" data-vani-drawer-close autofocus aria-label="{{ __('theme::common.close') }}"
        class="inline-flex size-11 shrink-0 items-center justify-center text-foreground active:bg-subtle focus-visible:outline-2 focus-visible:outline-primary">
        <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
    </button>
</div>
