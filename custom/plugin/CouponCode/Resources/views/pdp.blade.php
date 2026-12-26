{{-- Trang sản phẩm (slot pdp.before_add_to_cart): mã công khai áp cho sản phẩm này. Giống nhau với mọi khách (cache được).
     Thu gọn sẵn để không đẩy bộ chọn và nút mua xuống. --}}
<section class="mt-4 text-sm" data-vani-coupon-offers>
    <details class="rounded-[var(--radius-theme)] bg-subtle px-3.5">
        <summary class="vani-summary min-h-11">
            <h2 class="vani-panel-title text-primary">{{ __('vani-coupon-code::texts.pdp.title') }} <span class="tabular-nums text-muted">({{ count($offers) }})</span></h2>
            <svg class="size-4 shrink-0 text-muted transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg>
        </summary>
        <ul class="divide-y divide-border border-t border-border">
            @foreach ($offers as $offer)
                <li class="flex items-start gap-3 py-3">
                    @include('vani-coupon-code::offer', ['offer' => $offer])
                    <button type="button" class="vani-button-outline vani-button-sm shrink-0" data-vani-coupon-copy="{{ $offer['code'] }}">{{ __('vani-coupon-code::texts.pdp.copy') }}</button>
                </li>
            @endforeach
        </ul>
    </details>
    <script src="{{ $scriptSrc }}" defer data-vani-coupon-script></script>
</section>
