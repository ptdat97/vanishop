{{-- Thanh tiến độ miễn phí giao (vani.promotion-rules). $progress: FreeShippingProgress::forPresented --}}
<div class="my-4 rounded-[var(--radius-theme)] bg-surface p-3.5 text-sm" data-vani-free-shipping>
    <p @class(['font-medium text-olive' => $progress['achieved']])>{{ $progress['message'] }}</p>
    <div class="mt-2.5 h-1.5 overflow-hidden rounded-[var(--radius-theme)] bg-subtle" role="progressbar" aria-label="{{ $progress['message'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress['percent'] }}">
        <div class="h-full rounded-[var(--radius-theme)] bg-primary" style="width: {{ $progress['percent'] }}%;@if ($progress['color']) background-color: {{ $progress['color'] }};@endif"></div>
    </div>
</div>
