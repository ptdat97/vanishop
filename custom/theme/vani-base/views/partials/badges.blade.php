{{-- Nhãn chung của thẻ và trang sản phẩm ($badges: `badges` của API, ADR-065). Plugin thêm nhãn bằng StorefrontDisplay, không sửa file này. --}}
@php($tones = [
    'neutral' => 'bg-surface text-foreground', 'primary' => 'bg-primary text-surface', 'accent' => 'bg-accent/10 text-accent',
    'success' => 'bg-emerald-700 text-white', 'info' => 'bg-sky-700 text-white', 'warning' => 'bg-amber-700 text-white',
    'danger' => 'bg-red-600 text-white', 'dark' => 'bg-slate-900 text-white',
])
@foreach ($badges as $badge)
    <x-vani::product-card-label :text="$badge['label']" :suffix="$badge['suffix']" :accent-color="$badge['color']" :class="$badge['color'] === null ? ($tones[$badge['tone']] ?? $tones['neutral']) : 'text-white'" data-vani-badge="{{ $badge['code'] }}" />
@endforeach
