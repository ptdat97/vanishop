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
         giá hiện tại không nhận (đổi địa chỉ, phương thức giao) hiện lý do — đặt hàng với mã đó bị từ chối. 0.5.196: một dòng
         gọn, chi tiết trong popup (nằm trong form checkout: nút là nút submit của form). --}}
    <div class="space-y-2 border-t border-border pt-5" data-checkout-vouchers>
        @include('theme::partials.voucher-trigger', ['dialogId' => 'voucher-dialog-checkout', 'codes' => $vouchers['codes'] ?? []])
        @foreach ($vouchers['codes'] ?? [] as $attached)
            @if ($attached['message'])<p class="text-red-600" data-voucher-rejected>{{ $attached['code'] }}: {{ $attached['message'] }}</p>@endif
        @endforeach
        @if ($voucherNotice ?? null)
            <p class="text-slate-500" data-voucher-notice>{{ $voucherNotice }} {{ __('theme::checkout.voucher_optional_hint') }}</p>
        @endif
        @include('theme::partials.modal', [
            'id' => 'voucher-dialog-checkout',
            'title' => __('theme::common.discount_code'),
            'dialogClass' => 'vani-voucher-dialog',
            'contentView' => 'theme::partials.checkout-voucher-dialog',
            'contentData' => ['vouchers' => $vouchers ?? null],
            'dataAttributes' => ['data-voucher-dialog' => true, 'data-vani-modal-autoopen' => $errors->has('voucher_code')],
        ])
    </div>

    <dl class="space-y-2 border-t border-border pt-5">
        <div class="flex justify-between"><dt>{{ __('theme::checkout.subtotal') }}</dt><dd data-vani-value="quote.subtotal" data-vani-amount="{{ $quote['subtotal']['amount'] }}">{{ $quote['subtotal']['formatted'] }}</dd></div>
        @if ($quote['discount']['amount'] > 0)
            <div class="flex justify-between text-accent"><dt>{{ __('theme::common.discount') }}</dt><dd data-vani-value="quote.discount" data-vani-amount="{{ $quote['discount']['amount'] }}">-{{ $quote['discount']['formatted'] }}</dd></div>
        @endif
        {{-- Vì sao giảm giá như vậy (0.5.199): khuyến mãi bị giới hạn theo mức giảm tối đa, mã thay khuyến mãi khác, khuyến mãi tự động không áp thêm. --}}
        @foreach ($quote['adjustments'] ?? [] as $adjustment)
            @if ($adjustment['note'] ?? null)
                <p class="text-xs text-slate-500" data-pricing-note><span class="font-medium">{{ $adjustment['code'] ?? $adjustment['label'] }}:</span> {{ $adjustment['note'] }}</p>
            @endif
        @endforeach
        @foreach ($quote['skipped_promotions'] ?? [] as $skipped)
            <p class="text-xs text-slate-500" data-pricing-note>{{ $skipped['message'] }}</p>
        @endforeach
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
