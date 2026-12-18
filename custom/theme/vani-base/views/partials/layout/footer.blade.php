{{-- Chân trang cửa hàng: cột menu, liên hệ, bản quyền, phương thức thanh toán; kèm thanh điều hướng đáy trên điện thoại. --}}
<footer class="vani-site-footer mt-16 border-t border-border bg-background md:mt-28">
    <div class="container grid gap-x-8 gap-y-10 py-12 text-sm text-muted sm:grid-cols-2 lg:grid-cols-4 lg:py-20">
        @forelse ($shell['menus']['footer'] as $location => $items)
            <nav aria-label="{{ $location }}" data-menu="{{ $location }}">
                @include('theme::partials.menu-list', ['items' => $items])
            </nav>
        @empty
            <nav aria-labelledby="footer-help-heading">
                <h2 id="footer-help-heading" class="vani-panel-title text-primary">{{ __('theme::layout.help') }}</h2>
                <a href="{{ vani_route('storefront.track') }}">{{ __('theme::common.track_order') }}</a>
            </nav>
        @endforelse
        <x-vani::hook-slot name="vani.storefront.footer.columns" />
        @if ($contact = $shell['contact'])
            <div>
                <h2 class="vani-panel-title text-primary">{{ __('theme::layout.contact') }}</h2>
                <address class="flex flex-col items-start not-italic wrap-anywhere" data-vani-footer-contact>
                    @if ($contact['phone'])<a href="{{ $contact['phone_href'] }}">{{ $contact['phone'] }}</a>@endif
                    @if ($contact['email'])<a href="mailto:{{ $contact['email'] }}">{{ $contact['email'] }}</a>@endif
                    @if ($contact['address'])<p>{!! nl2br(e($contact['address'])) !!}</p>@endif
                    @if ($contact['socials'] !== [])
                        <p class="flex flex-wrap gap-x-3">
                            @foreach ($contact['socials'] as $social)<a href="{{ $social['url'] }}" rel="noopener" target="_blank">{{ $social['network'] }}</a>@endforeach
                        </p>
                    @endif
                </address>
            </div>
        @endif
        <div class="col-span-full flex flex-wrap items-center justify-between gap-3 border-t border-border pt-6 text-[11px] tracking-heading uppercase">
            <p>{{ $shell['copyright'] }}</p>
            @if ($shell['payment_methods'] !== [])
                <ul class="flex flex-wrap gap-x-4 gap-y-1" aria-label="{{ __('theme::layout.payment_methods') }}">
                    @foreach ($shell['payment_methods'] as $payment)<li>{{ $payment }}</li>@endforeach
                </ul>
            @endif
        </div>
    </div>
</footer>
{{-- Điện thoại: thanh điều hướng cố định đáy màn hình (ngoài menu di động); trang đặt mục đang mở bằng @section('bottom_nav', …). --}}
@include('theme::partials.bottom-nav', ['current' => trim($__env->yieldContent('bottom_nav'))])
