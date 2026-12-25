{{-- Mũi tên có thân của link "xem thêm" và "lên đầu trang" (hình "arrow-right" / "arrow-up" của Lucide): direction = right | up. Cỡ mặc định size-4. --}}
@props(['direction' => 'right'])
<svg {{ $attributes->merge(['class' => $attributes->has('class') ? '' : 'size-4 shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $direction === 'up' ? 'm5 12 7-7 7 7M12 19V5' : 'M5 12h14M12 5l7 7-7 7' }}"/></svg>
