{{--
    Nút dùng chung của theme (lớp `vani-button*` trong css/app.css):
      <x-theme::button type="submit">Lưu</x-theme::button>
      <x-theme::button variant="primary" size="lg" block>Đặt hàng</x-theme::button>
      <x-theme::button variant="outline" :href="$url">Xem tất cả</x-theme::button>
    variant: default (nút đặc gọn) | primary (nút chính chữ hoa) | secondary (viền màu chính, đi cạnh nút chính) |
    outline (nút viền) | danger (nút đỏ, thao tác không hoàn tác) | link (link chữ có gạch chân).
    size: md (mặc định) | sm | lg. block: rộng hết khung. href → thẻ <a>, không có → <button> (type mặc định "button").
    Thuộc tính khác (data-*, name, value, disabled, class bổ sung…) đi thẳng vào thẻ.
--}}
@props(['variant' => 'default', 'size' => 'md', 'href' => null, 'type' => 'button', 'block' => false])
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
        'vani-button-sm' => $size === 'sm' && $variant !== 'link',
        'vani-button-lg' => $size === 'lg' && $variant !== 'link',
        'w-full' => $block,
    ];
@endphp
@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
