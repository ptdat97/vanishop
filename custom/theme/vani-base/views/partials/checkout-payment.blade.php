<fieldset id="checkout-payment" tabindex="-1" class="vani-checkout-group" data-checkout-payment>
    <legend class="vani-checkout-heading">{{ __('theme::checkout.payment') }}</legend>
    <p class="-mt-2 mb-3 text-sm text-slate-500">{{ __('theme::checkout.payment_secure') }}</p>
    <div class="vani-checkout-choices">
    @forelse ($quote['payment_methods'] as $method)
        <label class="vani-checkout-choice">
            <input type="radio" name="payment_method" value="{{ $method['code'] }}" @checked(($values['payment_method'] ?? $quote['payment_methods'][0]['code'] ?? null) === $method['code'])>
            {{ $method['label'] }}
        </label>
    @empty
        <p class="text-sm text-red-600">{{ __('theme::checkout.no_payment_method') }}</p>
    @endforelse
    </div>
    @error('payment_method')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
</fieldset>
