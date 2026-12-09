<aside id="checkout-summary" tabindex="-1" class="min-w-0 scroll-mt-24 space-y-5 text-sm" data-checkout-summary>
    <h2 class="sr-only">{{ __('theme::checkout.order_summary') }}</h2>
    <ul class="space-y-4">
        @foreach ($quote['lines'] as $line)
            <li class="flex items-center gap-4">
                <span class="relative shrink-0">
                    @if ($line['image_url'] ?? null)
                        <img src="{{ $line['image_url'] }}" alt="" width="64" height="64" loading="lazy" class="size-16 rounded-lg border border-border bg-white object-cover">
                    @else
                        <span class="block size-16 rounded-lg border border-border bg-white" aria-hidden="true"></span>
                    @endif
                    <span class="absolute -right-2 -top-2 min-w-5 rounded-full bg-slate-600 px-1.5 text-center text-xs font-medium leading-5 text-white" aria-label="{{ __('theme::checkout.quantity_badge', ['quantity' => $line['quantity']]) }}">{{ $line['quantity'] }}</span>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block break-words font-medium">{{ $line['name'] }}</span>
                    @if (($line['variant_label'] ?? '') !== '')<span class="block text-xs text-slate-500">{{ $line['variant_label'] }}</span>@endif
                </span>
                <span class="shrink-0">{{ $line['total']['formatted'] }}</span>
            </li>
        @endforeach
    </ul>
    <x-vani::hook-slot name="vani.storefront.checkout.order_summary" :args="[$quote]" />

    {{-- Mã giảm giá của giỏ (0.5.194): tối đa một mã giảm giá sản phẩm + một mã giảm phí giao; mỗi mã có nút bỏ riêng. Mã báo
         giá hiện tại không nhận (đổi địa chỉ, phương thức giao) hiện lý do — đặt hàng với mã đó bị từ chối. --}}
    <div class="space-y-2 border-t border-border pt-5" data-checkout-vouchers>
        @foreach ($vouchers['codes'] ?? [] as $attached)
            <div class="flex items-center justify-between gap-2 rounded-md border border-dashed border-border px-3 py-2" data-checkout-voucher="{{ $attached['code'] }}">
                <span>{{ __('theme::cart.voucher_code', ['code' => $attached['code']]) }}
                    @if ($attached['discount']['amount'] > 0)<span class="text-emerald-700">(−{{ $attached['discount']['formatted'] }})</span>@endif
                    @if ($attached['message'])<span class="block text-red-600" data-voucher-rejected>{{ $attached['message'] }}</span>@endif
                </span>
                <button type="submit" name="voucher_remove" value="{{ $attached['code'] }}" formnovalidate class="shrink-0 text-slate-500 underline">{{ __('theme::cart.remove_code') }}</button>
            </div>
        @endforeach
        @if ($vouchers['can_add'] ?? true)
            <div class="flex gap-3">
                <label for="voucher_code" class="sr-only">{{ __('theme::common.discount_code') }}</label>
                <input id="voucher_code" name="voucher_code" value="{{ old('voucher_code') }}" placeholder="{{ __('theme::common.discount_code') }}" class="vani-checkout-input min-w-0 flex-1">
                <button type="submit" name="action" value="quote" class="min-h-11 rounded-md border border-border bg-white px-4 font-medium hover:bg-slate-50">{{ __('theme::common.apply') }}</button>
            </div>
        @endif
        @error('voucher_code')<p role="alert" class="text-red-600" data-voucher-error>{{ $message }}</p>@enderror
        @if ($voucherNotice ?? null)
            <p class="text-slate-500" data-voucher-notice>{{ $voucherNotice }} {{ __('theme::checkout.voucher_optional_hint') }}</p>
        @endif
    </div>

    <dl class="space-y-2 border-t border-border pt-5">
        <div class="flex justify-between"><dt>{{ __('theme::checkout.subtotal') }}</dt><dd data-vani-value="quote.subtotal" data-vani-amount="{{ $quote['subtotal']['amount'] }}">{{ $quote['subtotal']['formatted'] }}</dd></div>
        @if ($quote['discount']['amount'] > 0)
            <div class="flex justify-between text-accent"><dt>{{ __('theme::common.discount') }}</dt><dd data-vani-value="quote.discount" data-vani-amount="{{ $quote['discount']['amount'] }}">-{{ $quote['discount']['formatted'] }}</dd></div>
        @endif
        <div class="flex justify-between"><dt>{{ __('theme::checkout.shipping') }}</dt><dd data-vani-value="quote.shipping_fee" data-vani-amount="{{ $quote['shipping_fee']['amount'] }}">{{ $quote['shipping_fee']['formatted'] }}</dd></div>
        @foreach ($quote['fees'] ?? [] as $fee)
            <div class="flex justify-between"><dt>{{ $fee['label'] }}</dt><dd data-vani-value="quote.fee" data-vani-amount="{{ $fee['amount']['amount'] }}">{{ $fee['amount']['formatted'] }}</dd></div>
        @endforeach
        <div class="flex items-baseline justify-between gap-3 pt-3 text-lg font-semibold"><dt>{{ __('theme::checkout.total') }}</dt><dd class="flex items-baseline gap-2"><span class="text-xs font-normal text-slate-500">{{ $quote['total']['currency'] }}</span><span data-total data-vani-value="quote.total" data-vani-amount="{{ $quote['total']['amount'] }}">{{ $quote['total']['formatted'] }}</span></dd></div>
        @if ($quote['tax_included']['amount'] > 0)
            <p class="text-xs text-slate-500">{{ __('theme::checkout.tax_included_amount', ['amount' => $quote['tax_included']['formatted']]) }}</p>
        @endif
    </dl>

    <x-vani::hook-slot name="vani.storefront.checkout.after_summary" :args="[$quote]" />
    <x-vani::hook-slot name="vani.storefront.checkout.before_submit" :args="[$quote]" />
</aside>
