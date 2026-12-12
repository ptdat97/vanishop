@use('Modules\Shared\Support\LocalizedUrls')
{{-- Header máy tính (≥ md): logo trái, menu chính giữa, cụm thao tác phải (tìm kiếm, slot plugin, ngôn ngữ, tài khoản, giỏ). --}}
<div class="mx-auto hidden container grid-cols-[1fr_auto_1fr] items-center gap-x-4 px-4 py-2 md:grid" data-vani-header="desktop">
    <a href="{{ LocalizedUrls::route('storefront.home') }}" class="min-w-0 break-words justify-self-start text-lg font-semibold tracking-[-0.035em] text-primary sm:text-xl">{{ config('app.name') }}</a>
    <nav class="flex items-center justify-center gap-4" aria-label="{{ __('theme::layout.main_menu') }}">
        @if ($shell['menus']['header'] !== null)
            @include('theme::partials.menu', ['items' => $shell['menus']['header']])
        @else
            <a href="{{ LocalizedUrls::route('storefront.categories') }}">{{ __('theme::common.categories') }}</a>
            <a href="{{ LocalizedUrls::route('storefront.brands') }}">{{ __('theme::common.brands') }}</a>
        @endif
        <x-vani::hook-slot name="vani.storefront.header.nav" class="flex flex-wrap items-center gap-4 ml-4" />
    </nav>
    <div class="flex items-center justify-self-end gap-1">
        <button type="button" class="vani-header-action"
            data-js-only data-vani-search-open data-vani-modal-open="vani-search-modal" aria-label="{{ __('theme::common.search') }}" aria-haspopup="dialog" aria-controls="vani-search-modal">
            <i data-lucide="search" class="size-5" aria-hidden="true"></i>
        </button>
        <x-vani::hook-slot name="vani.storefront.header.actions" />
        @if (count($seo['switcher'] ?? []) > 1)
            <nav aria-label="{{ __('theme::layout.language') }}" class="flex gap-1 text-xs uppercase">
                @foreach ($seo['switcher'] as $option)
                    <a href="{{ $option['url'] }}" hreflang="{{ $option['locale'] }}" lang="{{ $option['locale'] }}" title="{{ $option['label'] }}" @if ($option['current']) aria-current="true" class="font-semibold" @else class="text-slate-500" @endif>{{ $option['locale'] }}</a>
                @endforeach
            </nav>
        @endif
        {{-- Không CDN: render sẵn theo khách. Trang cache CDN: render như khách vãng lai; JS (/_vani/phien) cập nhật nhãn + số món. --}}
        <a href="{{ $shell['account']['url'] }}"
            class="vani-header-action"
            data-vani-account aria-label="{{ $shell['account']['label'] }}" title="{{ $shell['account']['label'] }}">
            <i data-lucide="user-round" class="size-5" aria-hidden="true"></i>
        </a>
        @include('theme::partials.header.cart')
    </div>
</div>
