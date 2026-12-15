{{-- Một mã: ưu đãi, điều kiện, HSD. $offer: CouponPresenter Offer (+ applicable/applied/message ở ví). --}}
<div class="min-w-0 flex-1">
    <p class="font-medium text-foreground">{{ $offer['title'] }}
        <span class="ms-1 rounded-[var(--radius-theme)] border border-border bg-subtle px-1.5 py-0.5 font-mono text-xs">{{ $offer['code'] }}</span>
        @if ($offer['personal'])<span class="ms-1 text-xs text-gold">{{ __('vani-coupon-code::texts.wallet.personal') }}</span>@endif
    </p>
    @if (! empty($offer['description_html']))
        <div class="vani-prose mb-4 text-sm text-muted">{!! $offer['description_html'] !!}</div>
    @elseif ($offer['description'] !== '')<p class="text-muted">{{ $offer['description'] }}</p>@endif
    @if ($offer['conditions'] !== [])<p class="text-xs text-muted">{{ implode(' · ', $offer['conditions']) }}</p>@endif
    <p class="text-xs tabular-nums text-muted">
        {{ $offer['expires_at'] === null ? __('vani-coupon-code::texts.offer.no_expiry') : __('vani-coupon-code::texts.offer.expires', ['date' => $offer['expires_at']]) }}
        @if ($offer['remaining'] !== null) · {{ __('vani-coupon-code::texts.offer.remaining', ['count' => $offer['remaining']]) }}@endif
    </p>
    @if (($offer['message'] ?? null) !== null)<p class="text-xs text-gold" data-vani-coupon-message>{{ $offer['message'] }}</p>@endif
</div>
