{{-- Đầu trang tối giản của trang thanh toán: tên cửa hàng + giỏ, không menu/tìm kiếm — khách tập trung đặt hàng. --}}
<header class="vani-checkout-header border-b border-border bg-background">
    <div class="container flex items-center justify-between gap-4 py-4">
        <a href="{{ vani_route('storefront.home') }}" class="min-w-0 wrap-anywhere font-serif text-xl font-normal tracking-[0.04em] text-primary sm:text-2xl">{{ config('app.name') }}</a>
        <a href="{{ vani_route('storefront.cart') }}" class="vani-header-action text-primary" aria-label="{{ __('theme::checkout.return_to_cart') }}" title="{{ __('theme::checkout.return_to_cart') }}">
            <i data-lucide="shopping-bag" class="size-5 stroke-[1.5]" aria-hidden="true"></i>
        </a>
    </div>
</header>
