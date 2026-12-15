{{-- Giá của một biến thể (`colors[].variants[].price`): JS thay vào chỗ giá khi khách chọn size. --}}
<span class="font-medium tabular-nums text-primary" data-price>{{ $price['amount']['formatted'] }}</span>
@if ($price['compare_at'])
    <s class="ml-1 text-sm tabular-nums text-muted">{{ $price['compare_at']['formatted'] }}</s>
@endif
@if ($price['discount_percent'])
    <span class="ml-1 text-xs font-medium tabular-nums text-gold">-{{ $price['discount_percent'] }}%</span>
@endif
