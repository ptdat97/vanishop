{{-- Đếm ngược tới $at (ISO 8601), mỗi đơn vị một ô. JS điền và cập nhật mỗi giây. --}}
<div class="flex gap-2 text-center" role="timer" data-vani-countdown="{{ $at }}">
    @foreach (['d' => 'day', 'h' => 'hour', 'm' => 'minute', 's' => 'second'] as $unit => $label)
        <span class="min-w-11 rounded-[var(--radius-theme)] bg-white px-2 py-2 text-black">
            <span class="block text-xl leading-tight font-semibold tabular-nums" data-unit="{{ $unit }}">00</span>
            <span class="block text-xs">{{ __('vani-pricing-campaign::texts.storefront.'.$label) }}</span>
        </span>
    @endforeach
</div>
