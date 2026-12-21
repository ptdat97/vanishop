{{--
    Menu di động — Split Category Navigation (CategoryDiscovery): header + ô tìm kiếm, cột trái mục cấp 1, cột phải
    banner / nhóm / lưới của mục đang chọn. Thanh điều hướng dưới nằm ngoài menu (theme::partials.bottom-nav).

    Nguồn dữ liệu (js/mobile-category-nav.js chuẩn hoá về cùng một dạng, không gắn ngành hàng):
    1. $items = menu vị trí "mobile" của Admin (Giao diện → Menu; chưa xuất bản → menu "header"), đã phân giải ở server
       — nhúng JSON, không gọi thêm API. Cấp 1 có con → cột trái (ảnh cấp 1 = banner), cấp 2 có con → tiêu đề nhóm,
       mục lá → ô lưới (ảnh của mục). Cấp 1 không có con → dòng link full ngang dưới vùng chia đôi.
    2. $items = null (chưa có menu nào) → cây danh mục Catalog qua Storefront API `GET /api/storefront/v1/categories`
       (ADR-044), tải lần đầu mở drawer, skeleton trong lúc chờ. Không có banner (muốn có banner thì tạo menu "Di động").
    Markup nằm trong <template> của các partial `theme::partials.mobile-category-nav.*` — theme con override từng file.
--}}
<div class="flex min-h-0 flex-1 flex-col bg-surface" data-vani-mobile-menu data-vani-category-nav
    data-source="{{ route('api.storefront.v1.categories.index') }}" data-locale="{{ app()->getLocale() }}"
    data-category-url="{{ vani_route('storefront.category', '__vani_slug__') }}">
    @if ($items !== null)
        <script type="application/json" data-cnav-items>@json($items)</script>
    @endif
    @include('theme::partials.mobile-category-nav.header')
    {{-- Mục cấp 1 không có con: link full ngang dưới vùng chia đôi; khi không có tab thì danh sách chiếm cả drawer. --}}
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
        @include('theme::partials.mobile-category-nav.sidebar')
        @include('theme::partials.mobile-category-nav.content')
    </div>

</div>
