<div class="min-h-0 flex-1 divide-y divide-border overflow-y-auto overscroll-contain px-5 pb-4 text-sm sm:px-6" data-vani-filter-scroll>
    {{-- Bộ lọc theo cấu hình Admin → Catalog → Bộ lọc (thứ tự, bật/tắt, kiểu hiển thị); link thường (SEO). Mỗi nhóm là <details open>: thu gọn được, không cần JS; listing.js giữ nhóm đã thu gọn khi dựng lại. --}}
    @foreach ($listingView['filters'] as $filter)
        @if ($filter['display'] === 'range')
            {{-- Khoảng giá niêm yết: form GET, giữ các bộ lọc đang chọn. --}}
            <details open class="py-4" data-filter="{{ $filter['key'] }}">
                <summary class="vani-summary min-h-11"><h2 class="vani-panel-title text-primary">{{ $filter['label'] }}</h2><svg class="size-4 shrink-0 text-muted transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg></summary>
                <form method="get" action="{{ $listingView['action'] }}" class="mt-3 space-y-3" data-vani-listing-range data-price-scale="{{ $filter['range']['scale'] }}">
                    @foreach ($filter['range']['hidden_fields'] as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 md:gap-3">
                        <input type="number" name="price_min" min="0" step="{{ $filter['range']['step'] }}" inputmode="numeric" value="{{ $filter['range']['min_value'] }}" placeholder="{{ $filter['range']['min_placeholder'] }}"
                            aria-label="{{ __('theme::catalog.price_from') }}" class="min-h-11 w-full min-w-0 rounded-[var(--radius-theme)] border border-border bg-surface px-3 text-base tabular-nums focus:border-primary sm:text-sm">
                        <span aria-hidden="true" class="text-muted">–</span>
                        <input type="number" name="price_max" min="0" step="{{ $filter['range']['step'] }}" inputmode="numeric" value="{{ $filter['range']['max_value'] }}" placeholder="{{ $filter['range']['max_placeholder'] }}"
                            aria-label="{{ __('theme::catalog.price_to') }}" class="min-h-11 w-full min-w-0 rounded-[var(--radius-theme)] border border-border bg-surface px-3 text-base tabular-nums focus:border-primary sm:text-sm">
                    </div>
                    <div class="flex flex-wrap items-center gap-x-3">
                        <x-theme::button type="submit" variant="outline">{{ __('theme::common.apply') }}</x-theme::button>
                        @if ($filter['range']['clear_url'])
                            <a href="{{ $filter['range']['clear_url'] }}" class="vani-text-link text-muted">{{ __('theme::catalog.clear_price_filter') }}</a>
                        @endif
                    </div>
                </form>
            </details>
            @continue
        @endif
        <details open class="py-4" data-filter="{{ $filter['key'] }}">
            <summary class="vani-summary min-h-11"><h2 class="vani-panel-title text-primary">{{ $filter['label'] }}</h2><svg class="size-4 shrink-0 text-muted transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg></summary>
            <ul @class(['mt-2 flex flex-wrap gap-2' => $filter['display'] === 'swatch', 'mt-1 grid gap-y-0.5 md:grid-cols-2 md:gap-x-6' => $filter['display'] !== 'swatch'])>
                @foreach ($filter['options'] as $option)
                    <li>
                        <a href="{{ $option['url'] }}" @if ($option['active']) aria-current="true" @endif data-filter-option="{{ $option['label'] }}"
                           @class(['flex min-h-11 items-center gap-1.5', 'size-11 shrink-0 justify-center rounded-[var(--radius-full)] border border-border hover:border-primary aria-[current=true]:border-primary aria-[current=true]:outline-1 aria-[current=true]:-outline-offset-1 aria-[current=true]:outline-primary' => $filter['display'] === 'swatch', 'font-medium text-primary underline decoration-gold underline-offset-4' => $option['active'] && $filter['display'] !== 'swatch', 'text-foreground hover:text-primary' => ! $option['active'] && $filter['display'] !== 'swatch'])
                           @if ($filter['display'] === 'swatch') title="{{ $option['label'] }} ({{ $option['count'] }})" @endif>
                            @if ($filter['display'] === 'swatch')
                                <span class="block size-8 rounded-[var(--radius-full)] border border-border" style="background: {{ $option['swatch'] ?? '#e5e3dc' }}"></span>
                                <span class="sr-only">{{ $option['label'] }} ({{ $option['count'] }})</span>
                            @else
                                <span class="min-w-0 wrap-anywhere">{{ $option['label'] }}</span> <span class="shrink-0 tabular-nums text-muted">({{ $option['count'] }})</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </details>
    @endforeach
    <div class="pt-4 empty:hidden"><x-vani::hook-slot name="vani.storefront.plp.filters" :args="[$listing]" /></div>
</div>
