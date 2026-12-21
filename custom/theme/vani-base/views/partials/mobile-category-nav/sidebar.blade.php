{{-- CategorySidebar — hàng mục lá phía trên, bên dưới là tablist cấp 1 và nội dung danh mục. --}}
<div class="flex min-h-0 flex-1 flex-col">
    <div class="flex min-h-0 flex-1 border-t border-border">
        <div class="flex w-[84px] shrink-0 flex-col bg-surface">
            <div class="max-h-[40%] shrink-0 overflow-y-auto overscroll-contain pb-[env(safe-area-inset-bottom)] data-full:max-h-none data-full:flex-1" data-cnav-rows-box>
                <ul class="divide-y divide-border border-b border-border" data-cnav-rows hidden></ul>
                <x-vani::hook-slot name="vani.storefront.header.nav" class="flex flex-col items-stretch gap-1 border-b border-border px-1 py-2 text-center text-[9px] tracking-[0.08em] uppercase text-muted" />

                <template data-cnav-template="row">
                    <li>
                        <a class="flex min-h-12 items-center justify-center gap-0.5 px-1 text-center text-[10px] leading-snug text-foreground [-webkit-tap-highlight-color:transparent] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary active:bg-subtle" data-cnav-link>
                            <span class="line-clamp-2 min-w-0 break-words" data-cnav-name></span>
                            <span class="shrink-0 rounded-[var(--radius-theme)] bg-subtle px-0.5 text-[8px] font-medium leading-3 text-muted" data-cnav-badge="new" hidden>{{ __('theme::catalog.new') }}</span>
                            <span class="shrink-0 rounded-[var(--radius-theme)] bg-subtle px-0.5 text-[8px] font-medium leading-3 text-muted" data-cnav-badge="sale" hidden>{{ __('theme::catalog.sale') }}</span>
                        </a>
                    </li>
                </template>
            </div>
            <div class="relative min-h-0 flex-1 overflow-y-auto overscroll-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" data-cnav-sidebar>
                <div role="tablist" aria-orientation="vertical" aria-label="{{ __('theme::common.categories') }}" data-cnav-tabs>
                    <div data-cnav-skeleton aria-hidden="true">
                        @foreach (range(1, 9) as $index)
                            <span class="mx-auto my-[17px] block h-3.5 w-10 animate-pulse rounded-[var(--radius-theme)] bg-subtle"></span>
                        @endforeach
                    </div>
                </div>
                @include('theme::partials.mobile-category-nav.sidebar-item')
            </div>
        </div>
        <div class="min-w-0 flex-1" data-cnav-split>
            @include('theme::partials.mobile-category-nav.content')
        </div>
    </div>
</div>
