{{--
    Vùng và thành phố chọn từ danh mục địa giới của nước giao (Việt Nam: tỉnh/thành, phường/xã); app.js tải cấp dưới theo vùng.
    $prefix: 'shipping_address' (checkout) hoặc null · $values: giá trị theo khoá ô · $divisions: AddressOptions::form()['divisions'] · $variant.
--}}
@php
    $key = fn (string $field): string => $prefix === null ? $field : "{$prefix}.{$field}";
    $name = fn (string $field): string => $prefix === null ? $field : "{$prefix}[{$field}]";
    $labels = $divisions['labels'];
    $inline = array_map(mb_strtolower(...), $labels);
    $chooseCity = __('theme::common.select_division', ['name' => $inline['city']]);
    $regionFirst = __('theme::common.select_division_first', ['name' => $inline['region']]);
    $variant ??= 'default';
@endphp
<x-theme::field for="region_code" :error="$key('region_code')" :label="$labels['region']" :variant="$variant" class="min-w-0">
    <x-theme::select id="region_code" :name="$name('region_code')" autocomplete="address-level1" :required="$prefix === null" :data-required="__('checkout::messages.address_missing.region_code', $inline)" data-region-select data-regions-url="{{ url('/api/storefront/v1/address/'.$divisions['country'].'/regions') }}">
        <option value="">{{ __('theme::common.select_division', ['name' => $inline['region']]) }}</option>
        @foreach ($divisions['regions'] as $region)
            <option value="{{ $region['code'] }}" @selected(($values[$key('region_code')] ?? '') === $region['code'])>{{ $region['name'] }}</option>
        @endforeach
    </x-theme::select>
</x-theme::field>
<x-theme::field for="city_code" :error="$key('city_code')" :label="$labels['city']" :variant="$variant" class="min-w-0">
    {{-- Lọc danh sách gõ không dấu (app.js hiện ô khi danh sách dài). --}}
    <input type="search" hidden placeholder="{{ __('theme::common.search_division_hint', ['name' => $inline['city']]) }}" aria-label="{{ __('theme::common.search_division', ['name' => $inline['city']]) }}" aria-controls="city_code" autocomplete="off" class="{{ $variant === 'checkout' ? 'vani-checkout-input mt-2' : 'vani-input mt-1' }}" data-city-filter>
    <x-theme::select id="city_code" :name="$name('city_code')" autocomplete="address-level2" :required="$prefix === null" :data-required="__('checkout::messages.address_missing.city_code', $inline)" data-city-select :data-choose="$chooseCity" :data-region-first="$regionFirst" :data-no-match="__('theme::common.no_matching_division', ['name' => $inline['city']])">
        <option value="">{{ $divisions['cities'] === [] ? $regionFirst : $chooseCity }}</option>
        @foreach ($divisions['cities'] as $city)
            <option value="{{ $city['code'] }}" @selected(($values[$key('city_code')] ?? '') === $city['code'])>{{ $city['name'] }}</option>
        @endforeach
    </x-theme::select>
    <button type="button" hidden data-city-retry class="vani-text-link mt-2 text-xs">{{ __('theme::checkout.retry_divisions', ['name' => $inline['city']]) }}</button>
</x-theme::field>
