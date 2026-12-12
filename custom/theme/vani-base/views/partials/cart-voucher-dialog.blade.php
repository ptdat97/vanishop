@use('Modules\Shared\Support\LocalizedUrls')
{{--
    Nội dung popup mã giảm giá của giỏ (0.5.196): mã đang gắn (bỏ từng mã), ô nhập khi còn chỗ, lỗi, ví mã của plugin
    (slot vani.storefront.voucher.picker, args: context). Form POST; cart.js gửi JSON và dựng lại vùng giỏ.
    $voucher: như cart-voucher · $context: cart (vani-base; theme con có thể dùng `mini_cart`).
--}}
<div class="space-y-4 overflow-y-auto p-4 text-sm">
    @if ($voucher === null || $voucher['can_add'])
        <form action="{{ LocalizedUrls::route('storefront.cart.voucher') }}" method="post" class="flex gap-2" data-cart-voucher-form>
            @csrf
            <label for="voucher-code-{{ $context }}" class="sr-only">{{ __('theme::common.discount_code') }}</label>
            <input id="voucher-code-{{ $context }}" name="code" autocomplete="off" placeholder="{{ __('theme::cart.voucher_placeholder') }}" required maxlength="64"
                   class="min-w-0 flex-1 rounded-md border border-slate-300 px-3 py-2 uppercase">
            <x-theme::button type="submit">{{ __('theme::common.apply') }}</x-theme::button>
        </form>
    @else
        <p class="text-slate-500" data-voucher-full>{{ __('theme::cart.voucher_full') }}</p>
    @endif
    <p role="alert" class="text-red-600" data-cart-voucher-error @unless ($errors->has('code')) hidden @endunless>{{ $errors->first('code') }}</p>

    @if (($voucher['codes'] ?? []) !== [])
        <section class="space-y-2">
            <h3 class="font-medium">{{ __('theme::cart.voucher_applied') }}</h3>
            @foreach ($voucher['codes'] as $attached)
                <div class="flex items-center justify-between gap-2 rounded-md border border-dashed border-emerald-500 bg-emerald-50/50 px-3 py-2" data-cart-voucher-code="{{ $attached['code'] }}">
                    <span><span class="font-mono font-medium">{{ $attached['code'] }}</span>
                        @if ($attached['discount']['amount'] > 0)<span class="text-emerald-700">−{{ $attached['discount']['formatted'] }}</span>@endif
                    </span>
                    <form action="{{ LocalizedUrls::route('storefront.cart.voucher') }}" method="post" data-cart-voucher-form>
                        @csrf
                        <input type="hidden" name="remove" value="{{ $attached['code'] }}">
                        <button type="submit" class="text-slate-500 underline">{{ __('theme::cart.remove_code') }}</button>
                    </form>
                </div>
            @endforeach
        </section>
    @endif

    <x-vani::hook-slot name="vani.storefront.voucher.picker" :args="[$context]" />
</div>
