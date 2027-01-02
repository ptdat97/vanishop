{{-- Người nhận và địa chỉ của đơn, để khách kiểm lại sau khi đặt. $order: OrderPresenter::present · $deliveryLines: AddressLines::of() --}}
<section class="min-w-0" data-order-delivery>
    <h2 class="vani-panel-title mb-3">{{ __('theme::common.delivery_address') }}</h2>
    <address class="space-y-1 not-italic">
        <p class="font-semibold text-foreground">{{ $order['customer']['full_name'] ?? '' }} · {{ vani_phone($order['customer']['phone'] ?? null) }}</p>
        @foreach ($deliveryLines as $line)
            <p class="text-muted">{{ $line }}</p>
        @endforeach
        @if ($order['shipping_method']['label'] ?? null)
            <p class="text-muted">{{ __('theme::checkout.shipping_method') }}: {{ $order['shipping_method']['label'] }}</p>
        @endif
    </address>
</section>
