<input type="hidden" name="expected_total" value="{{ $quote['total']['amount'] }}">
<input type="hidden" name="cart_version" value="{{ $quote['cart_version'] }}">
@include('theme::partials.checkout-summary-toggle')
@include('theme::partials.checkout-shipping')
@include('theme::partials.checkout-payment')
@include('theme::partials.checkout-summary')
@include('theme::partials.checkout-bar')
