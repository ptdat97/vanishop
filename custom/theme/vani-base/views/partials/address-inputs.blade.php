{{--
    Ô địa chỉ nhập tay: thành phố, vùng (nước không có danh mục địa giới) hoặc mã bưu chính. Dùng ở checkout và sổ địa chỉ.
    $fields: các ô cần in ('city', 'region', 'postal_code') · $prefix: 'shipping_address' (checkout) hoặc null · $values: giá trị theo
    khoá ô · $format: AddressOptions::form() · $variant · $switchable: khách đổi nước ngay trên trang — luôn in gợi ý "Không bắt buộc",
    js/address-form.js ẩn/hiện theo nước.
--}}
@php
    $key = fn (string $field): string => $prefix === null ? $field : "{$prefix}.{$field}";
    $name = fn (string $field): string => $prefix === null ? $field : "{$prefix}[{$field}]";
    $autocomplete = ['city' => 'address-level2', 'region' => 'address-level1', 'postal_code' => 'postal-code'];
    $isRequired = ['city' => true, 'region' => $format['region_required'], 'postal_code' => $format['postal_code_required']];
@endphp
@foreach ($fields as $field)
    <x-theme::field :for="$key($field)" :label="__('theme::common.'.$field)" :hint="$isRequired[$field] && ($field === 'city' || ! ($switchable ?? false)) ? null : __('theme::common.optional')" :variant="$variant ?? 'default'" class="min-w-0">
        <x-theme::input :id="$key($field)" :name="$name($field)" :autocomplete="$autocomplete[$field]" :value="$values[$key($field)] ?? ''" :required="$prefix === null && $field === 'city'" :data-required="$isRequired[$field] ? __('checkout::messages.address_missing.'.$field) : null" />
    </x-theme::field>
@endforeach
