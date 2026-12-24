{{--
    MobileBottomNavigation — thanh điều hướng cố định đáy màn hình điện thoại (< md), ngoài menu di động; layout render
    (trừ trang thanh toán). 3 mục, icon outline, mục đang mở màu nhấn: $current = search|cart|account (trang đặt
    `@section('bottom_nav', …)`). "Tìm kiếm" mở khung tìm kiếm toàn màn hình, "Giỏ hàng" mở giỏ mini — chưa có JS thì là link tới trang
    tương ứng. Trang chủ (logo) và danh mục (nút menu) đã có ở header mobile. Số món giỏ, link tài khoản: app.js cập nhật
    như ở header. Plugin thêm mục (trước Tài khoản) qua slot `vani.storefront.bottom_nav.items`: mỗi mục một
    `<li class="vani-bottom-nav-tab">` chứa link `.vani-bottom-nav-item` > `.vani-bottom-nav-icon` (+ `.vani-bottom-nav-badge`)
    và nhãn — class do theme định nghĩa (css/app.css).
--}}
@php($tabs = [
    ['key' => 'search', 'label' => __('theme::common.search'), 'icon' => 'search', 'url' => vani_route('storefront.search'),
        'attributes' => ['data-vani-drawer-open' => 'vani-search-drawer', 'aria-haspopup' => 'dialog', 'aria-controls' => 'vani-search-drawer']],
    ['key' => 'cart', 'label' => __('theme::common.cart'), 'icon' => 'shopping-bag', 'url' => vani_route('storefront.cart'),
        'attributes' => ['data-vani-cart-open' => true, 'aria-haspopup' => 'dialog']],
    ['key' => 'account', 'label' => __('theme::common.account'), 'icon' => 'user-round', 'url' => $shell['account']['url'], 'attributes' => ['data-vani-account' => true, 'data-vani-account-login-open' => true, 'data-vani-drawer-open' => 'vani-account-login', 'aria-haspopup' => 'dialog', 'aria-controls' => 'vani-account-login']],
])
@php($cartCount = $customerState['cart']['count'] ?? 0)
<nav aria-label="{{ __('theme::catalog.navigation_bar') }}" class="vani-bottom-nav border-t border-border bg-background pb-[env(safe-area-inset-bottom)] md:hidden" data-vani-bottom-nav>
    <ul class="flex h-[54px]">
        @foreach ($tabs as $tab)
            @if ($tab['key'] === 'account')
                <x-vani::hook-slot name="vani.storefront.bottom_nav.items" :wrap="false" />
            @endif
            <li class="vani-bottom-nav-tab">
                <a href="{{ $tab['url'] }}" @if ($tab['key'] === $current) aria-current="page" @endif
                    @foreach ($tab['attributes'] as $attribute => $value) {{ $attribute }}@if ($value !== true)="{{ $value }}"@endif @endforeach
                    class="vani-bottom-nav-item">
                    <span class="vani-bottom-nav-icon">
                        <i data-lucide="{{ $tab['icon'] }}" aria-hidden="true"></i>
                        @if ($tab['key'] === 'cart')
                            <span data-vani-cart-count @if ($cartCount === 0) hidden @endif class="vani-bottom-nav-badge">{{ $cartCount ?: '' }}</span>
                        @endif
                    </span>
                    <span class="max-w-full truncate">{{ $tab['label'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>
