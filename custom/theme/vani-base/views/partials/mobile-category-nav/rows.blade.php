{{--
    CategoryRows — mục cấp 1 không có danh mục con: mỗi mục một dòng link full ngang, dưới vùng chia đôi; kèm link phụ của
    plugin (slot vani.storefront.header.nav). Có vùng chia đôi → cao tối đa 40% drawer, cuộn riêng; không có (mọi mục cấp 1
    đều không con) → JS đặt data-full, danh sách chiếm cả drawer.
--}}
<div class="max-h-[40%] shrink-0 overflow-y-auto overscroll-contain bg-white pb-[env(safe-area-inset-bottom)] data-full:max-h-none data-full:flex-1" data-cnav-rows-box>
    <ul class="divide-y divide-gray-100 border-t border-gray-100" data-cnav-rows hidden></ul>
    <x-vani::hook-slot name="vani.storefront.header.nav" class="flex flex-wrap justify-center gap-x-4 gap-y-2 border-t border-gray-100 px-3 py-3 text-xs text-gray-600" />

    {{-- CategoryRow — huy hiệu Mới/Sale của menu cạnh tên. --}}
    <template data-cnav-template="row">
        <li>
            <a class="flex min-h-12 items-center justify-between gap-3 px-4 text-sm text-gray-700 [-webkit-tap-highlight-color:transparent] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary active:bg-gray-50" data-cnav-link>
                <span class="flex min-w-0 items-center gap-1.5">
                    <span class="truncate" data-cnav-name></span>
                    <span class="shrink-0 rounded-sm bg-emerald-600 px-1 text-[9px] font-semibold uppercase leading-4 text-white" data-cnav-badge="new" hidden>{{ __('theme::catalog.new') }}</span>
                    <span class="shrink-0 rounded-sm bg-red-600 px-1 text-[9px] font-semibold uppercase leading-4 text-white" data-cnav-badge="sale" hidden>Sale</span>
                </span>
                <span class="shrink-0 text-lg leading-none text-gray-400" aria-hidden="true">›</span>
            </a>
        </li>
    </template>
</div>
