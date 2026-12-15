{{-- Ví voucher trong popup mã giảm giá của giỏ và checkout (slot voucher.picker, Core 0.5.196). $context: cart | checkout. --}}
<section class="space-y-2 border-t border-border pt-4 text-sm" data-vani-coupon-wallet="{{ $context }}">
    <div class="flex items-center justify-between gap-2">
        <h2 class="vani-panel-title text-primary">{{ __('vani-coupon-code::texts.wallet.title') }}</h2>
        @if ($best !== null && ! collect($items)->firstWhere('code', $best)['applied'])
            <button type="button" class="vani-text-link text-sm" data-vani-coupon-use="{{ $best }}" @if (collect($items)->firstWhere('code', $best)['replaces'] ?? null) data-vani-coupon-replace="{{ collect($items)->firstWhere('code', $best)['replaces'] }}" @endif>{{ __('vani-coupon-code::texts.wallet.best') }}</button>
        @endif
    </div>
    <ul class="divide-y divide-border">
        @foreach ($items as $offer)
            <li class="flex items-start gap-3 py-2" data-vani-coupon="{{ $offer['code'] }}">
                @include('vani-coupon-code::offer', ['offer' => $offer])
                <div class="shrink-0 text-end">
                    @if ($offer['applicable'])<p class="tabular-nums text-olive">−{{ $offer['discount']['formatted'] }}</p>@endif
                    @if ($offer['applied'])
                        <span class="text-xs uppercase tracking-[0.1em] text-olive">{{ __('vani-coupon-code::texts.wallet.applied') }}</span>
                    @elseif ($offer['applicable'] && ($offer['replaces'] ?? null) !== null)
                        {{-- Mỗi đơn một mã mỗi loại (Core 0.5.194): khách chủ động đổi, không tự thay. --}}
                        <button type="button" class="vani-button-outline vani-button-sm" data-vani-coupon-use="{{ $offer['code'] }}" data-vani-coupon-replace="{{ $offer['replaces'] }}"
                                title="{{ __('vani-coupon-code::texts.wallet.switch_hint', ['code' => $offer['replaces']]) }}">{{ __('vani-coupon-code::texts.wallet.switch') }}</button>
                    @elseif ($offer['applicable'])
                        <button type="button" class="vani-button-outline vani-button-sm" data-vani-coupon-use="{{ $offer['code'] }}">{{ __('vani-coupon-code::texts.wallet.use') }}</button>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
    <script src="{{ $scriptSrc }}" defer data-vani-coupon-script></script>
</section>
