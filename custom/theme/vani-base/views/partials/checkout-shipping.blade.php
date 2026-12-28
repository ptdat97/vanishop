<fieldset id="checkout-shipping" tabindex="-1" class="vani-checkout-group" data-checkout-shipping>
    <legend class="vani-checkout-heading">{{ __('theme::checkout.shipping_method') }}</legend>
    <div class="vani-checkout-choices">
    @forelse ($quote['shipping_options'] as $option)
        <label class="vani-checkout-choice">
            <input type="radio" name="shipping_method" value="{{ $option['code'] }}" @checked(($values['shipping_method'] ?? $quote['shipping']['code'] ?? null) === $option['code'])>
            <span class="min-w-0 flex-1 wrap-break-word">{{ $option['label'] }}</span><span class="shrink-0 font-medium tabular-nums">{{ $option['fee']['amount'] === 0 ? __('theme::checkout.free') : $option['fee']['formatted'] }}</span>
        </label>
    @empty
        <p class="p-4 text-sm text-danger">{{ __('theme::checkout.no_delivery_method') }}</p>
    @endforelse
    </div>
    <x-theme::error name="shipping_method" id="shipping_method-error" />
</fieldset>
