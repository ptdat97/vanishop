{{--
    Biểu tượng Lucide dạng SVG nội tuyến: <x-theme::icon name="x" class="size-4" />. Dùng được trong <template> và HTML thay bằng JS
    (data-lucide chỉ dựng một lần lúc tải trang). Thêm hình: chép path từ lucide.dev, giữ tên Lucide. Cỡ mặc định size-5.
--}}
@props(['name'])
@php($path = [
    'arrow-left' => 'm12 19-7-7 7-7M19 12H5',
    'arrow-right' => 'M5 12h14M12 5l7 7-7 7',
    'arrow-up' => 'm5 12 7-7 7 7M12 19V5',
    'check' => 'M20 6 9 17l-5-5',
    'chevron-down' => 'm6 9 6 6 6-6',
    'chevron-left' => 'm15 18-6-6 6-6',
    'chevron-right' => 'm9 18 6-6-6-6',
    'play' => 'M5 5a2 2 0 0 1 3.008-1.728l11.997 6.998a2 2 0 0 1 .003 3.458l-12 7A2 2 0 0 1 5 19z',
    'star' => 'M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z',
    'x' => 'M18 6 6 18M6 6l12 12',
][$name])
<svg {{ $attributes->merge(['class' => $attributes->has('class') ? '' : 'size-5', 'stroke-width' => '1.5']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
