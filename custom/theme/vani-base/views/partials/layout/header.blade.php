{{-- Đầu trang cửa hàng, kèm popup tìm kiếm và menu di động mà nút ở đầu trang mở. --}}
<header class="vani-site-header sticky top-0 z-50 border-b border-border bg-background">
    {{-- Hai bản theo màn hình: desktop giữ bố cục đầy đủ, mobile gọn (menu · logo · giỏ). Slot header chỉ render ở bản desktop. --}}
    @include('theme::partials.header.desktop')
    @include('theme::partials.header.mobile')
</header>
<x-theme::modal id="vani-search-modal" :title="__('theme::layout.search_products')" class="vani-search-modal" data-vani-search-modal>
    @include('theme::partials.search-modal-content')
</x-theme::modal>
{{-- Menu "Di động" (chưa xuất bản → menu đầu trang); cả hai chưa có → cây danh mục Catalog qua Storefront API. --}}
<x-theme::drawer id="vani-mobile-menu" :title="__('theme::common.categories')" :header="false" class="vani-mobile-menu" data-vani-mobile-menu-dialog>
    @include('theme::partials.mobile-menu-content', ['id' => 'vani-mobile-menu', 'title' => __('theme::common.categories'), 'items' => $shell['menus']['mobile']])
</x-theme::drawer>
