{{--
    Thành phố, bang/vùng, mã bưu chính cho nước không dùng tỉnh/phường (ADR-061). Dùng ở checkout và sổ địa chỉ.
    $prefix: 'shipping_address' (checkout) hoặc null · $values: giá trị theo khoá ô · $format: AddressOptions::form() · $variant ·
    $switchable: khách đổi nước ngay trên trang — luôn in gợi ý "Không bắt buộc", js/address-form.js ẩn/hiện theo nước.
--}}
@php
    $key = fn (string $field): string => $prefix === null ? $field : "{$prefix}.{$field}";
    $name = fn (string $field): string => $prefix === null ? $field : "{$prefix}[{$field}]";
@endphp
@foreach ([
    ['city', __('theme::common.city'), 'address-level2', true],
    ['region', __('theme::common.region'), 'address-level1', $format['region_required']],
    ['postal_code', __('theme::common.postal_code'), 'postal-code', $format['postal_code_required']],
] as [$field, $label, $autocomplete, $required])
    <x-theme::field :for="$key($field)" :label="$label" :hint="$required && ($field === 'city' || ! ($switchable ?? false)) ? null : __('theme::common.optional')" :variant="$variant ?? 'default'" class="min-w-0">
        <x-theme::input :id="$key($field)" :name="$name($field)" :autocomplete="$autocomplete" :value="$values[$key($field)] ?? ''" :data-required="$required ? __('checkout::messages.address_missing.'.$field) : null" />
    </x-theme::field>
@endforeach
