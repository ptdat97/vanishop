{{-- Giỏ mini (0.3.93): bấm mở offcanvas bên phải (app.js tải nội dung qua JSON); link tới trang giỏ khi mở tab mới. Dùng ở cả header desktop và mobile — cart.js cập nhật mọi [data-vani-cart-count]. --}}
<a href="{{ vani_route('storefront.cart') }}" data-vani-cart-open aria-haspopup="dialog"
    class="relative vani-header-action"
    aria-label="{{ __('theme::common.cart') }}" title="{{ __('theme::common.cart') }}">
    <i data-lucide="shopping-bag" class="size-5" aria-hidden="true"></i>
    <span data-vani-cart-count @if (($customerState['cart']['count'] ?? 0) === 0) hidden @endif
        class="absolute -right-1 -top-1 min-w-5 rounded-full bg-primary px-1.5 text-center text-xs leading-5 text-white">{{ ($customerState['cart']['count'] ?? 0) ?: '' }}</span>
</a>
