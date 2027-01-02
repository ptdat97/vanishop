{{--
    Thông báo chung của trang sản phẩm và giỏ ($notices: `notices` của API, ADR-065). Plugin thêm câu bằng StorefrontDisplay,
    không sửa file này. $variantId: SKU đang chọn; câu có `variant_ids` chỉ hiện với SKU đó, product-variants.js đổi theo lựa chọn.
--}}
@php($tones = ['neutral' => 'text-muted', 'accent' => 'font-semibold text-accent', 'success' => 'text-olive', 'warning' => 'text-amber-700', 'danger' => 'text-danger'])
@if ($notices !== [])
    <div class="hidden gap-1.5 text-sm tabular-nums has-[>:not([hidden])]:grid" aria-live="polite" data-vani-notices>
        @foreach ($notices as $notice)
            <p class="{{ $tones[$notice['tone']] ?? $tones['neutral'] }}" data-vani-notice="{{ $notice['code'] }}" @if ($notice['variant_ids'] !== null) data-variants="{{ implode(' ', $notice['variant_ids']) }}" @if (! in_array($variantId ?? null, $notice['variant_ids'], true)) hidden @endif @endif>{{ $notice['text'] }}</p>
        @endforeach
    </div>
@endif
