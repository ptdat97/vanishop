{{-- $components: món của dòng bán theo set (ADR-059) — `components` của dòng giỏ, báo giá, đơn; rỗng với SKU thường. --}}
@if (($components ?? []) !== [])
    <ul class="mt-1 space-y-0.5 text-xs text-muted" aria-label="{{ __('theme::product.set_contents') }}" data-line-components>
        @foreach ($components as $item)
            <li>{{ $item['name'] }}@if ($item['variant'] !== '') ({{ $item['variant'] }})@endif <span class="tabular-nums">× {{ $item['quantity'] }}</span></li>
        @endforeach
    </ul>
@endif
