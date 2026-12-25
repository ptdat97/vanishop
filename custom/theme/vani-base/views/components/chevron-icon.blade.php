{{-- Mũi tên của nút trước / sau (hình "chevron-left" / "chevron-right" của Lucide): direction = left | right. Cỡ mặc định size-5. --}}
@props(['direction'])
<svg {{ $attributes->merge(['class' => $attributes->has('class') ? '' : 'size-5']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $direction === 'left' ? 'm15 18-6-6 6-6' : 'm9 18 6-6-6-6' }}"/></svg>
