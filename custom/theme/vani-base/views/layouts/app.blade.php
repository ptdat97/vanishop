<!DOCTYPE html>
{{-- $shell: dữ liệu layout Core dựng sẵn (Storefront\View\Composers\LayoutComposer) — layout chỉ in ra. --}}
@php($pageCache = $shell['page_cache'])
{{-- `@section('chrome', 'checkout')`: trang thanh toán dùng đầu trang tối giản (tên cửa hàng + giỏ), không menu/tìm kiếm/chân trang đầy đủ — khách tập trung đặt hàng. --}}
@php($checkoutChrome = trim($__env->yieldContent('chrome')) === 'checkout')
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if ($shell['session_url']) data-vani-session="{{ $shell['session_url'] }}" @endif>
<head>
    @include('theme::partials.layout.head')
</head>
<body @class(['min-h-screen bg-background font-sans text-foreground antialiased', 'vani-has-bottom-nav' => ! $checkoutChrome])>
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[100] focus:rounded-[var(--radius-theme)] focus:border focus:border-border focus:bg-surface focus:px-4 focus:py-2">{{ __('theme::layout.skip_to_content') }}</a>
    <x-vani::hook-slot name="vani.storefront.layout.body_start" />
    <x-vani::hook-slot name="vani.storefront.layout.header.before" />
    @if ($checkoutChrome)
        @include('theme::partials.layout.checkout-header')
    @else
        @include('theme::partials.layout.header')
    @endif
    <x-vani::hook-slot name="vani.storefront.layout.header.after" />

    <main id="main-content" tabindex="-1" @class(['container py-8 md:py-14' => ! $checkoutChrome])>
        <x-vani::hook-slot name="vani.storefront.layout.main.before" />
        @include('theme::partials.notification', ['pageCache' => $pageCache, 'toast' => true])

        @yield('content')
        <x-vani::hook-slot name="vani.storefront.layout.main.after" />
    </main>

    @if ($checkoutChrome)
        @include('theme::partials.layout.checkout-footer')
    @else
        @include('theme::partials.layout.footer')
    @endif
    <x-vani::hook-slot name="vani.storefront.layout.footer.after" />

    {{--
        Giỏ mini offcanvas (0.3.93): <dialog> mở bằng showModal() — khoá nền, giữ focus, Esc đóng. Nội dung = partial
        theme::partials.mini-cart do server render (CartController, JSON `html`).
    --}}
    <x-theme::drawer id="vani-cart-drawer" :title="__('theme::common.cart')" :close-attributes="['data-cart-close' => true]" class="vani-offcanvas" data-vani-offcanvas-cart>
        @include('theme::partials.cart-drawer-content')
    </x-theme::drawer>
    @include('theme::partials.account-login-drawer')
    @unless ($checkoutChrome)
        @include('theme::partials.quick-add-drawer')
    @endunless
    @include('theme::partials.layout.client-data')
    <x-vani::hook-slot name="vani.storefront.layout.body_end" />
    <x-theme::toast />
</body>
</html>
