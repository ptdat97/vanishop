{{--
    Chân trang tối giản của trang thanh toán (kiểu Shopify): link chính sách (menu "Chân trang thanh toán"), liên hệ, bản quyền;
    thẳng cột với form từ lg. Link chính sách mở tab mới để khách không mất thông tin đang nhập. Điện thoại: chừa chỗ cho thanh
    "Đặt hàng" cố định ở đáy (partials/checkout-bar).
--}}
<footer class="border-t border-border bg-surface pb-[calc(5.5rem+env(safe-area-inset-bottom))] text-xs text-muted lg:grid lg:grid-cols-2 lg:pb-0 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]" data-checkout-footer>
    <div class="space-y-2 px-5 py-5 sm:px-8 lg:ml-auto lg:w-full lg:max-w-[36rem] lg:px-12 xl:pr-16">
        @if ($shell['menus']['checkout'])
            <nav aria-label="{{ __('theme::checkout.store_policies') }}">
                <ul class="flex flex-wrap gap-x-5">
                    @foreach ($shell['menus']['checkout'] as $item)
                        @if ($item['url'] !== null)
                            <li><a href="{{ $item['url'] }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center underline underline-offset-4 hover:text-primary lg:min-h-8">{{ $item['label'] }}</a></li>
                        @endif
                    @endforeach
                </ul>
            </nav>
        @endif
        @if ($shell['contact'] && ($shell['contact']['phone'] || $shell['contact']['email']))
            <p class="flex flex-wrap items-center gap-x-5">
                @if ($shell['contact']['phone'])<a href="{{ $shell['contact']['phone_href'] }}" class="inline-flex min-h-11 items-center hover:text-primary lg:min-h-8">{{ $shell['contact']['phone'] }}</a>@endif
                @if ($shell['contact']['email'])<a href="mailto:{{ $shell['contact']['email'] }}" class="inline-flex min-h-11 items-center wrap-anywhere hover:text-primary lg:min-h-8">{{ $shell['contact']['email'] }}</a>@endif
            </p>
        @endif
        <p>{{ $shell['copyright'] }}</p>
    </div>
</footer>
