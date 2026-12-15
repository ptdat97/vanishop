{{--
    CategoryRows — mục cấp 1 không có danh mục con: mỗi mục một dòng link full ngang, dưới vùng chia đôi; kèm link phụ của
    plugin (slot vani.storefront.header.nav). Có vùng chia đôi → cao tối đa 40% drawer, cuộn riêng; không có (mọi mục cấp 1
    đều không con) → JS đặt data-full, danh sách chiếm cả drawer.
--}}
<div class="max-h-[40%] shrink-0 overflow-y-auto overscroll-contain bg-surface pb-[env(safe-area-inset-bottom)] data-full:max-h-none data-full:flex-1" data-cnav-rows-box>
    <ul class="divide-y divide-border border-t border-border" data-cnav-rows hidden></ul>
    <x-vani::hook-slot name="vani.storefront.header.nav" class="flex flex-wrap justify-center gap-x-4 gap-y-2 border-t border-border px-3 py-3 text-xs tracking-[0.12em] uppercase text-muted" />

    {{-- CategoryRow — huy hiệu Mới/Sale của menu cạnh tên. --}}
    <template data-cnav-template="row">
        <li>
            <a class="flex min-h-12 items-center justify-between gap-3 px-4 text-sm text-foreground [-webkit-tap-highlight-color:transparent] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary active:bg-subtle" data-cnav-link>
                <span class="flex min-w-0 items-center gap-1.5">
                    <span class="truncate" data-cnav-name></span>
                    <span class="shrink-0 rounded-[var(--radius-theme)] border border-border bg-subtle px-1 text-[9px] font-medium tracking-[0.1em] uppercase leading-4 text-muted" data-cnav-badge="new" hidden>{{ __('theme::catalog.new') }}</span>
                    <span class="shrink-0 rounded-[var(--radius-theme)] border border-border bg-subtle px-1 text-[9px] font-medium tracking-[0.1em] uppercase leading-4 text-muted" data-cnav-badge="sale" hidden>Sale</span>
                </span>
                <span class="shrink-0 text-lg leading-none text-muted" aria-hidden="true">›</span>
            </a>
        </li>
    </template>
</div>
