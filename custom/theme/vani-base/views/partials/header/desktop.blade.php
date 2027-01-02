{{-- Header máy tính (≥ md): logo trái, menu chính giữa, cụm thao tác phải (tìm kiếm, slot plugin, ngôn ngữ, tài khoản, giỏ).
    Máy tính bảng (md–lg): menu nhận hết bề rộng còn lại, chữ và khoảng cách nhỏ hơn, bỏ nhãn Mới/Sale ở cấp 1, để vừa một hàng. --}}
<div class="container hidden min-h-[4.5rem] grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-4 py-2.5 md:grid lg:grid-cols-[minmax(8rem,1fr)_auto_minmax(max-content,1fr)]" data-vani-header="desktop">
    <a href="{{ vani_route('storefront.home') }}" class="min-w-0 wrap-anywhere justify-self-start font-serif text-2xl font-semibold text-primary">
        @if ($shell['logo'])
            <img src="{{ $shell['logo'] }}" alt="{{ config('app.name') }}" class="max-h-12 max-w-48 object-contain">
        @else
            {{ config('app.name') }}
        @endif
    </a>
    <nav class="flex min-w-0 flex-wrap items-center justify-center gap-x-7 gap-y-1 text-sm font-semibold uppercase max-lg:text-xs [--tracking-heading:0.04em] wrap-anywhere" aria-label="{{ __('theme::layout.main_menu') }}">
        @if ($shell['menus']['header'] !== null)
            @include('theme::partials.menu', ['items' => $shell['menus']['header']])
        @else
            <a href="{{ vani_route('storefront.categories') }}" class="inline-flex min-h-11 items-center"><span class="vani-hover-underline">{{ __('theme::common.categories') }}</span></a>
            <a href="{{ vani_route('storefront.collections') }}" class="inline-flex min-h-11 items-center"><span class="vani-hover-underline">{{ __('theme::common.collections') }}</span></a>
            <a href="{{ vani_route('storefront.brands') }}" class="inline-flex min-h-11 items-center"><span class="vani-hover-underline">{{ __('theme::common.brands') }}</span></a>
        @endif
        <x-vani::hook-slot name="vani.storefront.header.nav" class="flex flex-wrap items-center gap-x-6 gap-y-1" />
    </nav>
    <div class="flex items-center justify-self-end gap-1 max-lg:gap-0">
        <button type="button" class="vani-header-action"
            data-js-only data-vani-search-open data-vani-drawer-open="vani-search-drawer" aria-label="{{ __('theme::common.search') }}" aria-haspopup="dialog" aria-controls="vani-search-drawer">
            <i data-lucide="search" class="size-5 stroke-[1.5]" aria-hidden="true"></i>
        </button>
        <x-vani::hook-slot name="vani.storefront.header.actions" />
        @if (count($seo['switcher'] ?? []) > 1)
            <nav aria-label="{{ __('theme::layout.language') }}" class="flex gap-2 px-1 text-xs uppercase" data-vani-header-languages>
                @foreach ($seo['switcher'] as $option)
                    <a href="{{ $option['url'] }}" hreflang="{{ $option['locale'] }}" lang="{{ $option['locale'] }}" title="{{ $option['label'] }}" @if ($option['current']) aria-current="true" class="inline-flex min-h-11 items-center font-semibold text-primary underline decoration-gold underline-offset-4" @else class="inline-flex min-h-11 items-center text-muted transition-colors hover:text-primary" @endif>{{ $option['locale'] }}</a>
                @endforeach
            </nav>
        @endif
        {{-- Không CDN: render sẵn theo khách. Trang cache CDN: render như khách vãng lai; JS (/_vani/phien) cập nhật nhãn + số món. --}}
        <a href="{{ $shell['account']['url'] }}"
            class="vani-header-action"
            data-vani-account-login-open data-vani-drawer-open="vani-account-login" aria-haspopup="dialog" aria-controls="vani-account-login"
            data-vani-account aria-label="{{ $shell['account']['label'] }}" title="{{ $shell['account']['label'] }}">
            <i data-lucide="user-round" class="size-5 stroke-[1.5]" aria-hidden="true"></i>
        </a>
        @include('theme::partials.header.cart')
    </div>
</div>
