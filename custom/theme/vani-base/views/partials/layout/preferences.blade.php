{{-- Chân trang: "Giao đến" (khi có hơn một thị trường, js/ship-to.js) và ngôn ngữ cho điện thoại (máy tính có ở header). --}}
@if ($shell['ship_to'] !== null)
    <label class="flex items-center gap-2">
        <span>{{ __('theme::layout.ship_to') }}</span>
        <x-theme::select bare class="min-h-11 max-w-56 border border-border bg-surface px-3 text-sm text-foreground" autocomplete="off" data-vani-ship-to="{{ $shell['ship_to']['cookie'] }}">
            @foreach ($shell['ship_to']['options'] as $option)
                <option value="{{ $option['country'] }}" data-currency="{{ $option['currency'] }}" @selected($option['selected'])>{{ $option['label'] }} ({{ $option['currency'] }})</option>
            @endforeach
        </x-theme::select>
    </label>
@endif
@if (count($seo['switcher'] ?? []) > 1)
    <nav aria-label="{{ __('theme::layout.language') }}" class="flex gap-4 md:hidden" data-vani-footer-languages>
        @foreach ($seo['switcher'] as $option)
            <a href="{{ $option['url'] }}" hreflang="{{ $option['locale'] }}" lang="{{ $option['locale'] }}" @if ($option['current']) aria-current="true" class="inline-flex min-h-11 items-center font-semibold text-primary underline decoration-gold underline-offset-4" @else class="inline-flex min-h-11 items-center" @endif>{{ $option['label'] }}</a>
        @endforeach
    </nav>
@endif
