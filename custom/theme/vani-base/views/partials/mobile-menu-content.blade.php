{{--
    Menu di động toàn màn hình: ô tìm kiếm, dải ngang mục cấp 1 (tab, rồi link của mục không có con), một vùng cuộn gồm
    nội dung tab đang chọn (banner, "Xem tất cả", nhóm) và lối tắt. Thanh điều hướng dưới nằm ngoài menu (theme::partials.bottom-nav).

    Nguồn dữ liệu (js/mobile-category-nav.js chuẩn hoá về cùng một dạng, không gắn ngành hàng):
    1. $items = menu vị trí "mobile" của Admin (Giao diện → Menu; chưa xuất bản → menu "header"), đã phân giải ở server
       — nhúng JSON, không gọi thêm API. Cấp 1 có con → tab (ảnh cấp 1 = banner), cấp 1 không con → link ở dải tab,
       cấp 2 có con → tiêu đề nhóm, mục lá → ô lưới (ảnh của mục).
    2. $items = null (chưa có menu nào) → cây danh mục Catalog qua Storefront API `GET /api/storefront/v1/categories`
       (ADR-044), tải lần đầu mở drawer, skeleton trong lúc chờ. Không có banner (muốn có banner thì tạo menu "Di động").
    Markup nằm trong <template> của các partial `theme::partials.mobile-category-nav.*`.
--}}
<div class="flex min-h-0 flex-1 flex-col bg-surface" data-vani-mobile-menu data-vani-category-nav
    data-source="{{ route('api.storefront.v1.categories.index') }}" data-locale="{{ app()->getLocale() }}"
    data-category-url="{{ vani_route('storefront.category', '__vani_slug__') }}">
    @if ($items !== null)
        <script type="application/json" data-cnav-items>@json($items)</script>
    @endif
    @include('theme::partials.mobile-category-nav.header')

    {{-- Một vùng cuộn dưới tab: nội dung tab đang chọn và lối tắt. --}}
    @include('theme::partials.mobile-category-nav.tabs')
    <div class="flex min-h-0 flex-1 flex-col overflow-y-auto overscroll-contain" data-cnav-scroll>
        @include('theme::partials.mobile-category-nav.content')
        @include('theme::partials.mobile-category-nav.shortcuts')
    </div>
</div>
