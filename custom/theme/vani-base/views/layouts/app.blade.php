<!DOCTYPE html>
{{-- $shell: dữ liệu layout Core dựng sẵn (Storefront\View\Composers\LayoutComposer) — layout chỉ in ra. --}}
@php($pageCache = $shell['page_cache'])
{{-- `@section('chrome', 'checkout')`: trang thanh toán dùng đầu trang tối giản (tên cửa hàng + giỏ), không menu/tìm kiếm/chân trang đầy đủ — khách tập trung đặt hàng. --}}
@php($checkoutChrome = trim($__env->yieldContent('chrome')) === 'checkout')
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if ($shell['session_url']) data-vani-session="{{ $shell['session_url'] }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Section `title`/`description`/`og_image`/`og_type` của trang (đã escape khi đặt); thiếu → giá trị cửa hàng ($shell['share']). --}}
    @php($pageTitle = trim($__env->yieldContent('title')))
    @php($pageDescription = trim($__env->yieldContent('description')) ?: e($shell['share']['description'] ?? ''))
    @php($pageCanonical = trim($__env->yieldContent('canonical')) ?: e($seo['canonical'] ?? ''))
    <title>@if ($pageTitle !== ''){!! $pageTitle !!} — @endif{{ config('app.name') }}</title>
    @if ($pageDescription !== '')<meta name="description" content="{!! $pageDescription !!}">@endif
    @if ($pageCanonical !== '')<link rel="canonical" href="{!! $pageCanonical !!}">@endif
    @if ($seo['robots'] ?? null)<meta name="robots" content="{{ $seo['robots'] }}">@endif
    {{-- Thẻ chia sẻ (Facebook, Zalo, X) — chỉ trang công khai được index. --}}
    @if (! ($seo['robots'] ?? null) && $pageCanonical !== '')
        @php($pageImage = trim($__env->yieldContent('og_image')) ?: e($shell['share']['image'] ?? ''))
        <meta property="og:type" content="{!! trim($__env->yieldContent('og_type')) ?: 'website' !!}">
        <meta property="og:site_name" content="{{ $shell['share']['site_name'] }}">
        <meta property="og:locale" content="{{ $shell['share']['locale'] }}">
        <meta property="og:url" content="{!! $pageCanonical !!}">
        <meta property="og:title" content="{!! $pageTitle !== '' ? $pageTitle : e($shell['share']['site_name']) !!}">
        @if ($pageDescription !== '')<meta property="og:description" content="{!! $pageDescription !!}">@endif
        @if ($pageImage !== '')<meta property="og:image" content="{!! $pageImage !!}">@endif
        <meta name="twitter:card" content="{{ $pageImage !== '' ? 'summary_large_image' : 'summary' }}">
    @endif
    @if ($shell['share']['json_ld'])<script type="application/ld+json">{!! $shell['share']['json_ld'] !!}</script>@endif
    @foreach ($seo['hreflang'] ?? [] as $hreflang => $href)<link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $href }}">@endforeach
    {{-- Token in thô (không escape): `&#039;` trong <style> làm hỏng font-family. Giá trị cửa hàng nhập đã lọc ở Themes::tokens() (chặn ;{}<>). --}}
    <style>:root{@foreach ($themeTokens ?? [] as $token => $value)--vani-{!! $token !!}:{!! $value !!};@endforeach}</style>
    {{-- Font mặc định của theme (Anivele, vite.config.js): chỉ nạp khi token `font-sans` còn dùng nó. --}}
    @if (str_contains((string) ($themeTokens['font-sans'] ?? ''), 'Anivele'))
        @fonts('anivele')
    @endif
    @vite(['custom/theme/vani-base/css/app.css', 'custom/theme/vani-base/js/app.js'])
    @stack('head')
    <x-vani::hook-slot name="vani.storefront.layout.head" :wrap="false" />
</head>
<body @class(['min-h-screen bg-background font-sans text-foreground antialiased', 'vani-has-bottom-nav' => ! $checkoutChrome])>
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[100] focus:rounded-[var(--radius-theme)] focus:border focus:border-border focus:bg-surface focus:px-4 focus:py-2">{{ __('theme::layout.skip_to_content') }}</a>
    <x-vani::hook-slot name="vani.storefront.layout.body_start" />
    <x-vani::hook-slot name="vani.storefront.layout.header.before" />
    @if ($checkoutChrome)
    <header class="vani-checkout-header border-b border-border bg-background">
        <div class="container flex items-center justify-between gap-4 py-4">
            <a href="{{ vani_route('storefront.home') }}" class="min-w-0 wrap-anywhere font-serif text-xl font-normal tracking-[0.04em] text-primary sm:text-2xl">{{ config('app.name') }}</a>
            <a href="{{ vani_route('storefront.cart') }}" class="vani-header-action text-primary" aria-label="{{ __('theme::checkout.return_to_cart') }}" title="{{ __('theme::checkout.return_to_cart') }}">
                <i data-lucide="shopping-bag" class="size-5 stroke-[1.35]" aria-hidden="true"></i>
            </a>
        </div>
    </header>
    @else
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
    @endif
    <x-vani::hook-slot name="vani.storefront.layout.header.after" />

    <main id="main-content" tabindex="-1" @class(['container py-6 md:py-10' => ! $checkoutChrome])>
        <x-vani::hook-slot name="vani.storefront.layout.main.before" />
        @include('theme::partials.notification', ['pageCache' => $pageCache, 'toast' => true])

        @yield('content')
        <x-vani::hook-slot name="vani.storefront.layout.main.after" />
    </main>

    @if ($checkoutChrome)
    <footer class="border-t border-border">
        <p class="container py-4 text-xs text-muted">{{ $shell['copyright'] }}</p>
    </footer>
    @else
    <footer class="mt-16 border-t border-border bg-subtle md:mt-24">
        <div class="container grid gap-x-8 gap-y-8 py-10 text-sm text-muted sm:grid-cols-2 lg:grid-cols-4 lg:py-16">
            @forelse ($shell['menus']['footer'] as $location => $items)
                <nav class="space-y-1" aria-label="{{ $location }}" data-menu="{{ $location }}">
                    @include('theme::partials.menu-list', ['items' => $items])
                </nav>
            @empty
                <nav aria-labelledby="footer-help-heading">
                    <h2 id="footer-help-heading" class="vani-panel-title mb-3 text-primary">{{ __('theme::layout.help') }}</h2>
                    <a href="{{ vani_route('storefront.track') }}" class="block">{{ __('theme::common.track_order') }}</a>
                </nav>
            @endforelse
            <x-vani::hook-slot name="vani.storefront.footer.columns" />
            @if ($contact = $shell['contact'])
                <div>
                    <h2 class="vani-panel-title mb-3 text-primary">{{ __('theme::layout.contact') }}</h2>
                    <address class="space-y-1 not-italic wrap-anywhere" data-vani-footer-contact>
                        @if ($contact['phone'])<a href="{{ $contact['phone_href'] }}" class="block">{{ $contact['phone'] }}</a>@endif
                        @if ($contact['email'])<a href="mailto:{{ $contact['email'] }}" class="block">{{ $contact['email'] }}</a>@endif
                        @if ($contact['address'])<p>{!! nl2br(e($contact['address'])) !!}</p>@endif
                        @if ($contact['socials'] !== [])
                            <p class="flex flex-wrap gap-3 pt-1">
                                @foreach ($contact['socials'] as $social)<a href="{{ $social['url'] }}" rel="noopener" target="_blank">{{ $social['network'] }}</a>@endforeach
                            </p>
                        @endif
                    </address>
                </div>
            @endif
            <div class="col-span-full flex flex-wrap items-center justify-between gap-3 border-t border-border pt-5 text-xs">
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
    @endif
    <x-vani::hook-slot name="vani.storefront.layout.footer.after" />

    {{-- Thay đổi giỏ của lần gửi trước → sự kiện `vani:cart-updated` (app.js). Trang có cache lấy qua /_vani/phien. --}}
    @if ($shell['cart_change'] !== null)
        <script type="application/json" data-vani-cart-change>@json($shell['cart_change'])</script>
    @endif
    @if ($shell['cart_changes'] !== [])
        <script type="application/json" data-vani-cart-changes>@json($shell['cart_changes'])</script>
    @endif
    {{-- Chuỗi giao diện cho app.js theo ngôn ngữ trang. --}}
    @php($jsStrings = ['wards_loading' => __('theme::js.wards_loading'), 'province_first' => __('theme::common.select_province_first'), 'choose_ward' => __('theme::common.select_ward'), 'wards_failed' => __('theme::js.wards_failed'), 'wards_no_match' => __('theme::js.wards_no_match'), 'member_price_from' => __('theme::js.member_price_from'), 'member_price' => __('theme::js.member_price'), 'member' => __('theme::js.member'), 'suggest_products' => __('theme::common.products'), 'suggest_categories' => __('theme::common.categories'), 'suggest_brands' => __('theme::common.brands'), 'suggest_all' => __('theme::js.suggest_all'), 'carousel_prev' => __('theme::js.carousel_prev'), 'carousel_next' => __('theme::js.carousel_next'), 'lightbox_prev' => __('theme::common.previous_image'), 'lightbox_next' => __('theme::common.next_image'), 'lightbox_close' => __('theme::common.close'), 'lightbox_zoom' => __('theme::js.lightbox_zoom'), 'lightbox_error' => __('theme::js.lightbox_error'), 'close' => __('theme::common.close'), 'request_failed' => __('theme::js.request_failed')])
    <script type="application/json" data-vani-i18n>@json($jsStrings)</script>
    {{--
        Giỏ mini offcanvas (0.3.93): <dialog> mở bằng showModal() — khoá nền, giữ focus, Esc đóng. Nội dung = partial
        theme::partials.mini-cart do server render (CartController, JSON `html`).
    --}}
    <x-theme::drawer id="vani-cart-drawer" :title="__('theme::common.cart')" :close-attributes="['data-cart-close' => true]" class="vani-offcanvas" data-vani-offcanvas-cart>
        @include('theme::partials.cart-drawer-content')
    </x-theme::drawer>
    {{-- URL cho window.vani (app.js) theo ngôn ngữ trang; giống nhau với mọi khách nên trang vẫn cache được. --}}
    <script type="application/json" data-vani-urls>@json($shell['urls'])</script>
    @if ($shell['toasts'])
        {{-- Toast plugin khai báo (storefrontToast()); toast.js hiện khi có sự kiện `vani:toast`. --}}
        <script type="application/json" data-vani-toasts>@json($shell['toasts'])</script>
    @endif
    @if ($customerState !== null)
        {{-- Cùng dữ liệu với /_vani/phien (trừ flash — đã render ở trên) để JS dựng giỏ mini, giá thành viên như trang cache CDN. --}}
        <script type="application/json" data-vani-session-state>@json($customerState)</script>
    @endif
    <x-vani::hook-slot name="vani.storefront.layout.body_end" />
    <x-theme::toast />
</body>
</html>
