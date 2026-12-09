{{--
    Mã giảm giá của giỏ (0.3.93) — trang giỏ và giỏ mini dùng chung. Form POST; app.js gửi JSON.
    $voucher: null | {code, codes: [{code, discount}], can_add, discount, total, rejection} (mã lưu trên giỏ, ADR-044).
    0.5.194: tối đa một mã giảm giá sản phẩm + một mã giảm phí giao; mỗi mã có nút bỏ riêng, mã cùng loại bị từ chối.
--}}
<div class="space-y-2" data-cart-voucher>
    @foreach ($voucher['codes'] ?? [] as $attached)
        <div class="flex items-center justify-between gap-2 rounded border border-dashed border-slate-300 px-3 py-2 text-sm" data-cart-voucher-code="{{ $attached['code'] }}">
            <span>{{ __('theme::cart.voucher_code', ['code' => $attached['code']]) }}
                @if ($attached['discount']['amount'] > 0)<span class="text-emerald-700">(−{{ $attached['discount']['formatted'] }})</span>@endif
            </span>
            <form action="{{ vani_route('storefront.cart.voucher') }}" method="post" data-cart-voucher-form>
                @csrf
                <input type="hidden" name="remove" value="{{ $attached['code'] }}">
                <button type="submit" class="text-slate-500 underline">{{ __('theme::cart.remove_code') }}</button>
            </form>
        </div>
    @endforeach
    @if ($voucher === null || $voucher['can_add'])
        <form action="{{ vani_route('storefront.cart.voucher') }}" method="post" class="flex gap-2" data-cart-voucher-form>
            @csrf
            <label for="cart-voucher-code" class="sr-only">{{ __('theme::common.discount_code') }}</label>
            <input id="cart-voucher-code" name="code" autocomplete="off" placeholder="{{ __('theme::common.discount_code') }}" required maxlength="64"
                   class="min-w-0 flex-1 rounded border border-slate-300 px-2 py-1.5 text-sm uppercase">
            <button type="submit" class="rounded border border-slate-300 px-3 text-sm">{{ __('theme::common.apply') }}</button>
        </form>
    @endif
    <p role="alert" class="text-sm text-red-600" data-cart-voucher-error @unless ($errors->has('code')) hidden @endunless>{{ $errors->first('code') }}</p>
</div>
