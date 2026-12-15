{{-- Header gọn: tên cửa hàng ở giữa, nút đóng bên phải, ô tìm kiếm bên dưới. $id/$title do layout truyền khi include mobile-menu-content (drawer `header=false`). --}}
<div class="shrink-0 bg-surface px-3 pt-[env(safe-area-inset-top)]">
    <h2 id="{{ $id }}-title" class="sr-only">{{ $title }}</h2>
    <div class="relative flex h-12 items-center justify-center">
        <a href="{{ vani_route('storefront.home') }}" class="max-w-[60%] truncate font-serif text-base font-normal tracking-[0.04em] text-primary">{{ config('app.name') }}</a>
        <button type="button" data-vani-drawer-close aria-label="{{ __('theme::common.close') }}"
            class="absolute right-0 inline-flex size-11 items-center justify-center rounded-[var(--radius-full)] border border-border text-xl leading-none text-muted active:bg-subtle focus-visible:outline-2 focus-visible:outline-primary">×</button>
    </div>
    <form action="{{ vani_route('storefront.search') }}" method="get" role="search" class="pb-3">
        <label for="vani-category-nav-q" class="sr-only">{{ __('theme::common.search') }}</label>
        <div class="relative">
            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 size-4 stroke-[1.35] -translate-y-1/2 text-muted" aria-hidden="true"></i>
            {{-- 16px: iOS không phóng to khi focus. --}}
            <input id="vani-category-nav-q" name="q" type="search" enterkeyhint="search" placeholder="{{ __('theme::common.search_products') }}"
                class="h-11 w-full rounded-[var(--radius-theme)] border border-border bg-subtle px-9 text-center text-base text-foreground focus-visible:-outline-offset-2 placeholder:text-xs placeholder:tracking-[0.12em] placeholder:uppercase placeholder:text-muted focus:border-primary focus:bg-surface">
        </div>
    </form>
</div>
