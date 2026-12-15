<div class="min-h-0 flex-1 divide-y divide-border overflow-y-auto overscroll-contain px-5 pb-[max(1rem,env(safe-area-inset-bottom))] text-sm sm:px-6">
    {{-- Bộ lọc theo cấu hình Admin → Catalog → Bộ lọc (thứ tự, bật/tắt, kiểu hiển thị); link thường (SEO). Mỗi nhóm là <details open>: thu gọn được, không cần JS; listing.js giữ nhóm đã thu gọn khi dựng lại. --}}
    @foreach ($listingView['filters'] as $filter)
        @if ($filter['display'] === 'range')
            {{-- Khoảng giá niêm yết: form GET, giữ các bộ lọc đang chọn. --}}
            <details open class="py-4" data-filter="{{ $filter['key'] }}">
                <summary class="vani-summary min-h-11"><h2 class="vani-panel-title text-primary">{{ $filter['label'] }}</h2><svg class="size-4 shrink-0 text-muted transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg></summary>
                <form method="get" action="{{ $listingView['action'] }}" class="mt-3 space-y-3" data-vani-listing-range>
                    @foreach ($filter['range']['hidden_fields'] as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <div class="flex items-center gap-2">
                        <input type="number" name="price_min" min="0" step="1000" inputmode="numeric" value="{{ $filter['range']['min_value'] }}" placeholder="{{ $filter['range']['min_placeholder'] }}"
                            aria-label="{{ __('theme::catalog.price_from') }}" class="min-h-11 w-full min-w-0 rounded-[var(--radius-theme)] border border-border bg-surface px-3 text-base tabular-nums focus:border-primary sm:text-sm">
                        <span aria-hidden="true" class="text-muted">–</span>
                        <input type="number" name="price_max" min="0" step="1000" inputmode="numeric" value="{{ $filter['range']['max_value'] }}" placeholder="{{ $filter['range']['max_placeholder'] }}"
                            aria-label="{{ __('theme::catalog.price_to') }}" class="min-h-11 w-full min-w-0 rounded-[var(--radius-theme)] border border-border bg-surface px-3 text-base tabular-nums focus:border-primary sm:text-sm">
                    </div>
                    <div class="flex items-center gap-3">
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
            <ul @class(['mt-2 flex flex-wrap gap-2' => $filter['display'] === 'swatch', 'mt-1 space-y-0.5' => $filter['display'] !== 'swatch'])>
                @foreach ($filter['options'] as $option)
                    <li>
                        <a href="{{ $option['url'] }}" @if ($option['active']) aria-current="true" @endif
                           @class(['flex min-h-11 items-center gap-1.5', 'min-w-11 justify-center' => $filter['display'] === 'swatch', 'font-medium text-primary underline decoration-gold underline-offset-4' => $option['active'] && $filter['display'] !== 'swatch', 'text-foreground hover:text-primary' => ! $option['active'] && $filter['display'] !== 'swatch'])
                           @if ($filter['display'] === 'swatch') title="{{ $option['label'] }} ({{ $option['count'] }})" @endif>
                            @if ($filter['display'] === 'swatch')
                                <span @class(['block h-7 w-7 rounded-[var(--radius-theme)] border', 'border-primary outline-1 outline-offset-2 outline-primary' => $option['active'], 'border-border' => ! $option['active']]) style="background: {{ $option['swatch'] ?? '#e5e3dc' }}"></span>
                                <span class="sr-only">{{ $option['label'] }} ({{ $option['count'] }})</span>
                            @else
                                {{ $option['label'] }} <span class="tabular-nums text-muted">({{ $option['count'] }})</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </details>
    @endforeach
    <div class="pt-4 empty:hidden"><x-vani::hook-slot name="vani.storefront.plp.filters" :args="[$listing]" /></div>
</div>
