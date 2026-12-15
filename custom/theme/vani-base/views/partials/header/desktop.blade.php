{{-- Header máy tính (≥ md): logo trái, menu chính giữa, cụm thao tác phải (tìm kiếm, slot plugin, ngôn ngữ, tài khoản, giỏ). --}}
<div class="container hidden min-h-16 grid-cols-[minmax(0,1fr)_minmax(0,2fr)_auto] items-center gap-x-4 py-2.5 md:grid xl:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_minmax(0,1fr)]" data-vani-header="desktop">
    <a href="{{ vani_route('storefront.home') }}" class="min-w-0 wrap-anywhere justify-self-start font-serif text-xl font-normal tracking-[0.04em] text-primary xl:text-2xl">{{ config('app.name') }}</a>
    <nav class="flex min-w-0 flex-wrap items-center justify-center gap-x-6 gap-y-1 text-xs tracking-[0.14em] uppercase wrap-anywhere" aria-label="{{ __('theme::layout.main_menu') }}">
        @if ($shell['menus']['header'] !== null)
            @include('theme::partials.menu', ['items' => $shell['menus']['header']])
        @else
            <a href="{{ vani_route('storefront.categories') }}" class="underline-offset-4 hover:underline hover:decoration-gold">{{ __('theme::common.categories') }}</a>
            <a href="{{ vani_route('storefront.brands') }}" class="underline-offset-4 hover:underline hover:decoration-gold">{{ __('theme::common.brands') }}</a>
        @endif
        <x-vani::hook-slot name="vani.storefront.header.nav" class="flex flex-wrap items-center gap-x-6 gap-y-1" />
    </nav>
    <div class="flex items-center justify-self-end gap-1">
        <button type="button" class="vani-header-action"
            data-js-only data-vani-search-open data-vani-modal-open="vani-search-modal" aria-label="{{ __('theme::common.search') }}" aria-haspopup="dialog" aria-controls="vani-search-modal">
            <i data-lucide="search" class="size-5 stroke-[1.35]" aria-hidden="true"></i>
        </button>
        <x-vani::hook-slot name="vani.storefront.header.actions" />
        @if (count($seo['switcher'] ?? []) > 1)
            <nav aria-label="{{ __('theme::layout.language') }}" class="flex gap-2 px-1 text-[11px] tracking-[0.14em] uppercase">
                @foreach ($seo['switcher'] as $option)
                    <a href="{{ $option['url'] }}" hreflang="{{ $option['locale'] }}" lang="{{ $option['locale'] }}" title="{{ $option['label'] }}" @if ($option['current']) aria-current="true" class="font-medium text-primary underline decoration-gold underline-offset-4" @else class="text-muted transition-colors hover:text-primary" @endif>{{ $option['locale'] }}</a>
                @endforeach
            </nav>
        @endif
        {{-- Không CDN: render sẵn theo khách. Trang cache CDN: render như khách vãng lai; JS (/_vani/phien) cập nhật nhãn + số món. --}}
        <a href="{{ $shell['account']['url'] }}"
            class="vani-header-action"
            data-vani-account aria-label="{{ $shell['account']['label'] }}" title="{{ $shell['account']['label'] }}">
            <i data-lucide="user-round" class="size-5 stroke-[1.35]" aria-hidden="true"></i>
        </a>
        @include('theme::partials.header.cart')
    </div>
</div>
