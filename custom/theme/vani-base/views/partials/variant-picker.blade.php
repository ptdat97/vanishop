@php($labels = [
    'sku' => __('theme::product.sku'),
    'in_stock' => __('theme::product.in_stock'),
    'low_stock' => __('theme::product.low_stock_status'),
    'out_of_stock' => __('theme::product.out_of_stock'),
    'sold_out' => __('theme::product.out_of_stock_parenthesized'),
    'unavailable' => __('theme::product.combination_unavailable'),
    'add_to_cart' => __('theme::product.add_to_cart'),
    'choose' => __('storefront::messages.choose_option', ['name' => ':name']),
])
@php($state = ['options' => $picker['client_options'], 'variants' => $picker['variants'], 'common_images' => $picker['common_images'], 'can_buy' => $canBuy, 'labels' => $labels])
<script type="application/json" data-variant-state>@json($state)</script>
<input type="hidden" name="pdp_product" value="{{ $productSlug }}">
{{-- Giữ giao diện đọc SKU bằng radio checked cho các hook hiện có. Form thường gửi các trục cho tới khi island sẵn sàng. --}}
<label hidden><input type="radio" name="variant_id" value="{{ $picker['selected']['id'] ?? '' }}" checked disabled></label>
@php($anySelected = collect($picker['options'])->contains(fn (array $axis): bool => collect($axis['values'])->contains('selected', true)))
<div class="space-y-4" data-variant-picker>
    {{-- Cụm trục bên trái, nút "Chọn lại" giữa bên phải: bỏ mọi lựa chọn và `?sku=` trên URL (ẩn khi chưa chọn gì). --}}
    <div class="flex items-center gap-3">
    <div class="min-w-0 flex-1 space-y-4">
    @foreach ($picker['options'] as $axis)
        <fieldset data-option-axis="{{ $axis['code'] }}" @if ($axis['missing']) data-missing @endif>
            <legend class="mb-2.5 text-[11px] tracking-[0.14em] uppercase text-muted">
                {{ $axis['name'] }}<span class="font-medium text-foreground" data-selected-option>@foreach ($axis['values'] as $value)@if ($value['selected']): {{ $value['name'] }}@endif @endforeach</span>
            </legend>
            {{-- Giá trị có ảnh nhãn hiện bằng ảnh; không có thì theo kiểu của loại (ô màu, nút, thả xuống). Trục thả xuống có ảnh nhãn → hiện thành ô. --}}
            @php($hasLabels = collect($axis['values'])->contains(fn (array $value): bool => filled($value['label_image_url'] ?? null)))
            @if ($axis['display_type'] === 'dropdown' && ! $hasLabels)
                <select name="axis[{{ $axis['code'] }}]" class="min-h-11 max-w-full rounded-[var(--radius-theme)] border border-border bg-surface px-3 text-base text-foreground focus:border-primary focus:outline-none sm:text-sm" aria-label="{{ $axis['name'] }}">
                    <option value="" @selected($axis['missing']) disabled>{{ $axis['name'] }}</option>
                    @foreach ($axis['values'] as $value)
                        <option value="{{ $value['code'] }}" data-option-id="{{ $value['id'] }}" @selected($value['selected'])>{{ $value['name'] }}{{ $value['status'] === 'available' ? '' : ' '.$labels[$value['status']] }}</option>
                    @endforeach
                </select>
            @else
                <div class="flex flex-wrap gap-2">
                    @foreach ($axis['values'] as $value)
                        @php($image = $value['label_image_url'] ?? null)
                        @php($swatch = ! $image && $axis['display_type'] === 'swatch')
                        <label data-option-status="{{ $value['status'] }}" @class([
                            'group/choice relative cursor-pointer transition-colors has-[:focus-visible]:outline has-[:focus-visible]:outline-2',
                            'rounded-[var(--radius-theme)] p-0.5 ring-1 ring-border has-[:checked]:ring-1 has-[:checked]:ring-primary data-[option-status=sold_out]:opacity-60 data-[option-status=unavailable]:opacity-40' => $image,
                            'rounded-full p-1.5 ring-1 ring-border has-[:checked]:ring-1 has-[:checked]:ring-primary data-[option-status=unavailable]:opacity-40' => $swatch,
                            'inline-flex min-h-11 min-w-12 items-center justify-center rounded-[var(--radius-theme)] border border-border bg-surface px-3.5 py-2 text-xs tracking-[0.08em] uppercase hover:border-primary has-[:checked]:border-primary has-[:checked]:bg-primary has-[:checked]:text-surface data-[option-status=sold_out]:text-muted data-[option-status=sold_out]:line-through data-[option-status=unavailable]:border-dashed data-[option-status=unavailable]:text-muted' => ! $image && ! $swatch,
                        ]) title="{{ $value['name'] }}">
                            <input type="radio" name="axis[{{ $axis['code'] }}]" value="{{ $value['code'] }}" data-option-id="{{ $value['id'] }}" class="sr-only" @checked($value['selected'])>
                            @if ($image)
                                <img src="{{ $image }}" alt="" class="block h-16 w-12 rounded-[var(--radius-theme)] object-cover" width="48" height="64" loading="lazy">
                            @elseif (! $swatch)
                                <span class="font-medium">{{ $value['name'] }}</span>
                            @elseif ($value['hex'] ?? null)
                                <span class="block h-8 w-8 rounded-full border border-border" style="background: {{ $value['hex'] }}"></span>
                            @elseif ($value['image_url'] ?? null)
                                <img src="{{ $value['image_url'] }}" alt="" class="block h-8 w-8 rounded-full border border-border object-cover" width="32" height="32" loading="lazy">
                            @else
                                <span class="flex h-8 min-w-8 items-center justify-center rounded-full px-2 text-xs">{{ $value['name'] }}</span>
                            @endif
                            @if ($swatch)
                                <span aria-hidden="true" class="pointer-events-none absolute inset-0 m-auto hidden h-px w-9 -rotate-45 bg-muted group-data-[option-status=sold_out]/choice:block"></span>
                            @elseif ($image)
                                <span aria-hidden="true" class="pointer-events-none absolute inset-0 m-auto hidden h-px w-16 -rotate-[53deg] bg-muted group-data-[option-status=sold_out]/choice:block"></span>
                            @endif
                            @if ($swatch || $image)
                                <span class="sr-only">{{ $value['name'] }}</span>
                            @endif
                        </label>
                    @endforeach
                </div>
            @endif
        </fieldset>
    @endforeach
    </div>
    <button type="button" class="shrink-0 self-center text-xs tracking-[0.08em] uppercase text-muted underline decoration-gold underline-offset-4 hover:text-primary" data-variant-reset @if (! $anySelected) hidden @endif>{{ __('theme::product.reset_selection') }}</button>
    </div>
    <p class="text-xs text-muted" aria-live="polite" data-variant-status @if ($picker['selected'] === null) hidden @endif>
        <span data-variant-sku>@if ($picker['selected']){{ str_replace(':sku', $picker['selected']['sku'], $labels['sku']) }}@endif</span>
        <span data-variant-availability @class(['text-danger' => ($picker['selected']['availability'] ?? null) === 'out_of_stock'])>@if ($picker['selected']['availability'] ?? null) · {{ $labels[$picker['selected']['availability']] }}@endif</span>
    </p>
</div>
