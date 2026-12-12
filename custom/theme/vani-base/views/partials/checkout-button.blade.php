@use('Modules\Shared\Support\LocalizedUrls')
{{--
    Nút "Thanh toán" của giỏ (0.3.95) — giỏ mini và trang giỏ dùng chung. Giỏ sẵn sàng: link checkout (giữ lựa chọn của
    khách). Chưa sẵn sàng vì khách bỏ chọn hoặc dòng đã chọn hết hàng, nhưng giỏ còn dòng mua được: form chọn các dòng đó
    rồi sang checkout trong một request (CartController::select, `checkout=1`). Không còn dòng nào mua được: nút khoá.
    $cart: giỏ (CartPresenter::present) · $size: cỡ nút (`md` mặc định, `lg` ở trang giỏ) · $block: rộng hết khung.
--}}
@if ($cart['checkout_ready'])
    <x-theme::button :href="LocalizedUrls::route('storefront.checkout')" variant="primary" :size="$size ?? 'md'" :block="$block ?? false">{{ __('theme::checkout.checkout') }}</x-theme::button>
@elseif (($cart['payable_line_ids'] ?? []) !== [])
    <form action="{{ LocalizedUrls::route('storefront.cart.select') }}" method="post" class="contents" data-cart-checkout-form>
        @csrf
        <input type="hidden" name="checkout" value="1">
        @foreach ($cart['payable_line_ids'] as $lineId)
            <input type="hidden" name="lines[]" value="{{ $lineId }}">
        @endforeach
        <x-theme::button type="submit" variant="primary" :size="$size ?? 'md'" :block="$block ?? false">{{ __('theme::checkout.checkout') }}</x-theme::button>
    </form>
@else
    <x-theme::button variant="primary" :size="$size ?? 'md'" :block="$block ?? false" disabled aria-disabled="true">{{ __('theme::checkout.checkout') }}</x-theme::button>
@endif
