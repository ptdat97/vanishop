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
    'chevron-left' => 'm15 18-6-6 6-6',
    'chevron-right' => 'm9 18 6-6-6-6',
    'play' => 'M5 5a2 2 0 0 1 3.008-1.728l11.997 6.998a2 2 0 0 1 .003 3.458l-12 7A2 2 0 0 1 5 19z',
    'x' => 'M18 6 6 18M6 6l12 12',
][$name])
<svg {{ $attributes->merge(['class' => $attributes->has('class') ? '' : 'size-5']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
