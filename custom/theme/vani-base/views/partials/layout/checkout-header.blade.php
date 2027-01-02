{{--
    Đầu trang tối giản của trang thanh toán (kiểu Shopify): logo (chưa có thì tên cửa hàng) + link về giỏ, không menu/tìm kiếm. Từ lg chia hai cột
    như form ở pages/checkout: tên thẳng mép trái cột thông tin, giỏ thẳng mép phải cột tóm tắt đơn.
--}}
<header class="border-b border-border bg-surface" data-checkout-header>
    <div class="flex items-center justify-between lg:grid lg:grid-cols-2 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
        <div class="min-w-0 px-5 py-4 sm:px-8 lg:ml-auto lg:w-full lg:max-w-[36rem] lg:px-12 xl:pr-16">
            <a href="{{ vani_route('storefront.home') }}" class="inline-flex min-h-11 items-center wrap-anywhere font-serif text-xl font-normal tracking-[0.04em] text-primary sm:text-2xl">
                @if ($shell['logo'])
                    <img src="{{ $shell['logo'] }}" alt="{{ config('app.name') }}" class="max-h-10 max-w-[55vw] object-contain sm:max-w-48">
                @else
                    {{ config('app.name') }}
                @endif
            </a>
        </div>
        <div class="flex shrink-0 justify-end px-3 sm:px-6 lg:w-full lg:max-w-[34rem] lg:px-10">
            <a href="{{ vani_route('storefront.cart') }}" class="vani-header-action text-primary" aria-label="{{ __('theme::checkout.return_to_cart') }}" title="{{ __('theme::checkout.return_to_cart') }}">
                <i data-lucide="handbag" class="size-5 stroke-[1.5]" aria-hidden="true"></i>
            </a>
        </div>
    </div>
</header>
