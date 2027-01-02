{{--
    Nút dùng chung của theme (lớp `vani-button*` trong css/parts/buttons.css):
      <x-theme::button type="submit">Lưu</x-theme::button>
      <x-theme::button variant="primary" size="xl" width="responsive">Đặt hàng</x-theme::button>
      <x-theme::button variant="outline" :href="$url">Xem tất cả</x-theme::button>
    variant: default (nút đặc gọn) | primary (nút chính chữ hoa) | secondary (viền màu chính, đi cạnh nút chính) |
    outline (nút viền) | danger (nút đỏ, thao tác không hoàn tác) | link (link chữ có gạch chân).
    size: xs | sm | md (mặc định) | lg | xl. width: auto (mặc định) | wide | full | responsive.
    block ưu tiên chiều rộng hết khung. href → thẻ <a>, không có → <button> (type mặc định "button").
    Thuộc tính khác (data-*, name, value, disabled, class bổ sung…) đi thẳng vào thẻ.
--}}
@props(['variant' => 'default', 'size' => 'md', 'href' => null, 'type' => 'button', 'block' => false, 'width' => 'auto'])
@php
    $classes = [
        match ($variant) {
            'primary' => 'vani-button-primary',
            'outline' => 'vani-button-outline',
            'secondary' => 'vani-button-secondary',
            'danger' => 'vani-button-danger',
            'link' => 'vani-text-link',
            default => 'vani-button',
        },
        'vani-button-xs' => $size === 'xs' && $variant !== 'link',
        'vani-button-sm' => $size === 'sm' && $variant !== 'link',
        'vani-button-lg' => $size === 'lg' && $variant !== 'link',
        'vani-button-xl' => $size === 'xl' && $variant !== 'link',
        'vani-button-wide' => ! $block && $width === 'wide',
        'w-full md:w-auto' => ! $block && $width === 'responsive',
        'w-full' => $block || $width === 'full',
    ];
@endphp
@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
