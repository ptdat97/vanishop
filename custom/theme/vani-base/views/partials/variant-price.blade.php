{{-- Giá của một biến thể (`colors[].variants[].price`): JS thay vào chỗ giá khi khách chọn size. --}}
<span class="me-1 font-semibold tabular-nums text-primary" data-price>{{ $price['amount']['formatted'] }}</span>
@if ($price['compare_at'])
    <s class="me-1 whitespace-nowrap text-sm tabular-nums text-muted">{{ $price['compare_at']['formatted'] }}</s>
@endif
@if ($price['discount_percent'])
    <span class="whitespace-nowrap text-xs font-semibold tabular-nums text-gold">-{{ $price['discount_percent'] }}%</span>
@endif
