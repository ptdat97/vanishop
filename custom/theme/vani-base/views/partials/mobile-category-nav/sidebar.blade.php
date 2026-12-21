{{-- CategorySidebar — hàng mục lá phía trên, bên dưới là tablist cấp 1 và nội dung danh mục. --}}
<div class="flex min-h-0 flex-1 flex-col">
    <div class="max-h-[40%] shrink-0 overflow-y-auto overscroll-contain bg-surface pb-[env(safe-area-inset-bottom)] data-full:max-h-none data-full:flex-1" data-cnav-rows-box>
        <ul class="divide-y divide-border border-t border-border" data-cnav-rows hidden></ul>
        <x-vani::hook-slot name="vani.storefront.header.nav" class="flex flex-wrap justify-center gap-x-4 gap-y-2 border-t border-border px-3 py-3 text-xs tracking-[0.12em] uppercase text-muted" />

        <template data-cnav-template="row">
            <li>
                <a class="flex min-h-12 items-center justify-between gap-3 px-4 text-sm text-foreground [-webkit-tap-highlight-color:transparent] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary active:bg-subtle" data-cnav-link>
                    <span class="flex min-w-0 items-center gap-1.5">
                        <span class="truncate" data-cnav-name></span>
                        <span class="shrink-0 rounded-[var(--radius-theme)] bg-subtle px-1 text-[9px] font-medium tracking-[0.1em] uppercase leading-4 text-muted" data-cnav-badge="new" hidden>{{ __('theme::catalog.new') }}</span>
                        <span class="shrink-0 rounded-[var(--radius-theme)] bg-subtle px-1 text-[9px] font-medium tracking-[0.1em] uppercase leading-4 text-muted" data-cnav-badge="sale" hidden>{{ __('theme::catalog.sale') }}</span>
                    </span>
                    <span class="shrink-0 text-lg leading-none text-muted" aria-hidden="true">›</span>
                </a>
            </li>
        </template>
    </div>
    <div class="flex min-h-0 flex-1 border-t border-border" data-cnav-split>
        <div class="relative w-[84px] shrink-0 overflow-y-auto overscroll-contain bg-surface [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" data-cnav-sidebar>
            <div role="tablist" aria-orientation="vertical" aria-label="{{ __('theme::common.categories') }}" data-cnav-tabs>
                <div data-cnav-skeleton aria-hidden="true">
                    @foreach (range(1, 9) as $index)
                        <span class="mx-auto my-[17px] block h-3.5 w-10 animate-pulse rounded-[var(--radius-theme)] bg-subtle"></span>
                    @endforeach
                </div>
            </div>
            @include('theme::partials.mobile-category-nav.sidebar-item')
        </div>
        @include('theme::partials.mobile-category-nav.content')
    </div>
</div>
