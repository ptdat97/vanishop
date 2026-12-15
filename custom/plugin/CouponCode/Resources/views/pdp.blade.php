{{-- Trang sản phẩm (slot pdp.before_add_to_cart): mã công khai áp cho sản phẩm này. Giống nhau với mọi khách (cache được). --}}
<section class="my-4 space-y-2 text-sm" data-vani-coupon-offers>
    <h2 class="vani-panel-title text-primary">{{ __('vani-coupon-code::texts.pdp.title') }}</h2>
    <ul class="space-y-2">
        @foreach ($offers as $offer)
            <li class="flex items-start gap-3 rounded-[var(--radius-theme)] border border-border bg-surface p-3">
                @include('vani-coupon-code::offer', ['offer' => $offer])
                <button type="button" class="vani-button-outline vani-button-sm shrink-0" data-vani-coupon-copy="{{ $offer['code'] }}">{{ __('vani-coupon-code::texts.pdp.copy') }}</button>
            </li>
        @endforeach
    </ul>
    <script src="{{ $scriptSrc }}" defer data-vani-coupon-script></script>
</section>
