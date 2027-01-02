{{--
    Menu di động toàn màn hình, hai tầng thay nhau dưới cùng một thanh đầu (logo giữa, nút đóng phải):
    - tầng gốc `[data-cnav-main]`: dải ngang mục cấp 1, một vùng cuộn (mục cấp 2 cỡ lớn, "Xem tất cả", banner xếp dọc, tra cứu
      đơn) và thanh đáy cố định (tài khoản, ngôn ngữ);
    - tầng con `[data-cnav-sub]`: nút quay lại kèm tên mục cấp 2, danh sách mục cấp 3 có ảnh tròn.

    Nguồn dữ liệu (js/mobile-category-nav.js chuẩn hoá về cùng một dạng, không gắn ngành hàng):
    1. $items = menu vị trí "mobile" của Admin (Giao diện → Menu; chưa xuất bản → menu "header"), đã phân giải ở server
       — nhúng JSON, không gọi thêm API.
    2. $items = null (chưa có menu nào) → cây danh mục Catalog qua Storefront API `GET /api/storefront/v1/categories`
       (ADR-044), tải lần đầu mở drawer, skeleton trong lúc chờ. Không có banner (muốn có banner thì tạo menu "Di động").
    Markup nằm trong <template> của các partial `theme::partials.mobile-category-nav.*`.
--}}
<div class="flex min-h-0 flex-1 flex-col overflow-x-hidden bg-surface" data-vani-mobile-menu data-vani-category-nav
    data-source="{{ route('api.storefront.v1.categories.index') }}" data-locale="{{ app()->getLocale() }}"
    data-category-url="{{ vani_route('storefront.category', '__vani_slug__') }}">
    @if ($items !== null)
        <script type="application/json" data-cnav-items>@json($items)</script>
    @endif
    @include('theme::partials.mobile-category-nav.header')

    <div class="flex min-h-0 flex-1 flex-col" data-cnav-main>
        @include('theme::partials.mobile-category-nav.tabs')
        <div class="flex min-h-0 flex-1 flex-col overflow-y-auto overscroll-contain" data-cnav-scroll>
            @include('theme::partials.mobile-category-nav.content')
            <a href="{{ vani_route('storefront.track') }}" class="mt-auto flex min-h-11 items-center px-4 pb-4 text-sm text-muted active:opacity-70">{{ __('theme::common.track_order') }}</a>
        </div>
        @include('theme::partials.mobile-category-nav.footer')
    </div>
    @include('theme::partials.mobile-category-nav.sub')
</div>
