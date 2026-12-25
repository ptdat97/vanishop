<aside id="checkout-summary" tabindex="-1" class="min-w-0 scroll-mt-24 space-y-5 text-sm tabular-nums" data-checkout-summary>
    <h2 class="vani-panel-title sr-only text-primary lg:not-sr-only">{{ __('theme::checkout.order_summary') }}</h2>
    <ul class="divide-y divide-border border-b border-border">
        @foreach ($quote['lines'] as $line)
            <li class="flex items-center gap-4 py-4">
                <span class="relative shrink-0">
                    @if ($line['image_url'] ?? null)
                        <img src="{{ $line['image_url'] }}" alt="" width="64" height="64" loading="lazy" class="size-16 rounded-[var(--radius-theme)] bg-subtle object-cover">
                    @else
                        <span class="block size-16 rounded-[var(--radius-theme)] bg-subtle" aria-hidden="true"></span>
                    @endif
                    <span class="vani-badge absolute -right-2 -top-2 bg-primary font-medium" aria-label="{{ __('theme::checkout.quantity_badge', ['quantity' => $line['quantity']]) }}">{{ $line['quantity'] }}</span>
                </span>
                <div class="min-w-0 flex-1">
                    <span class="block break-words font-normal text-foreground">{{ $line['name'] }}</span>
                    @if (($line['variant_label'] ?? '') !== '')<span class="block text-xs text-muted">{{ $line['variant_label'] }}</span>@endif
                    @include('theme::partials.line-components', ['components' => $line['components']])
                </div>
                <span class="shrink-0 tabular-nums text-foreground">{{ $line['total']['formatted'] }}</span>
            </li>
        @endforeach
    </ul>
    <x-vani::hook-slot name="vani.storefront.checkout.order_summary" :args="[$quote]" />

    {{-- Mã giảm giá của giỏ (0.5.194): tối đa một mã giảm giá sản phẩm + một mã giảm phí giao; mỗi mã có nút bỏ riêng. Mã báo
         giá hiện tại không nhận (đổi địa chỉ, phương thức giao) hiện lý do — đặt hàng với mã đó bị từ chối. 0.5.196: một dòng
         gọn, chi tiết trong popup (nằm trong form checkout: nút là nút submit của form). --}}
    <div class="space-y-2 pt-1" data-checkout-vouchers @if ($voucherMessage ?? null) data-voucher-message="{{ $voucherMessage }}" @endif>
        @include('theme::partials.voucher-trigger', ['dialogId' => 'voucher-dialog-checkout', 'codes' => $vouchers['codes'] ?? []])
        @foreach ($vouchers['codes'] ?? [] as $attached)
            @if ($attached['message'])<p class="text-xs text-danger" data-voucher-rejected>{{ $attached['code'] }}: {{ $attached['message'] }}</p>@endif
        @endforeach
        @if ($voucherNotice ?? null)
            <p class="text-xs text-muted" data-voucher-notice>{{ $voucherNotice }} {{ __('theme::checkout.voucher_optional_hint') }}</p>
        @endif
        <x-theme::modal id="voucher-dialog-checkout" :title="__('theme::common.discount_code')" class="vani-voucher-dialog" data-voucher-dialog :data-vani-modal-autoopen="$errors->has('voucher_code')">
            @include('theme::partials.checkout-voucher-dialog', ['vouchers' => $vouchers ?? null])
        </x-theme::modal>
    </div>

    <dl class="space-y-2.5 border-t border-border pt-5">
        <div class="flex justify-between"><dt class="text-muted">{{ __('theme::checkout.subtotal') }}</dt><dd class="tabular-nums text-foreground" data-vani-value="quote.subtotal" data-vani-amount="{{ $quote['subtotal']['amount'] }}">{{ $quote['subtotal']['formatted'] }}</dd></div>
        @if ($quote['discount']['amount'] > 0)
            <div class="flex justify-between text-olive"><dt>{{ __('theme::common.discount') }}</dt><dd class="tabular-nums" data-vani-value="quote.discount" data-vani-amount="{{ $quote['discount']['amount'] }}">-{{ $quote['discount']['formatted'] }}</dd></div>
        @endif
        {{-- Vì sao giảm giá như vậy (0.5.199): khuyến mãi bị giới hạn theo mức giảm tối đa, mã thay khuyến mãi khác, khuyến mãi tự động không áp thêm. --}}
        @foreach ($quote['adjustments'] ?? [] as $adjustment)
            @if ($adjustment['note'] ?? null)
                <p class="text-xs text-muted" data-pricing-note><span class="font-medium">{{ $adjustment['code'] ?? $adjustment['label'] }}:</span> {{ $adjustment['note'] }}</p>
            @endif
        @endforeach
        @foreach ($quote['skipped_promotions'] ?? [] as $skipped)
            <p class="text-xs text-muted" data-pricing-note>{{ $skipped['message'] }}</p>
        @endforeach
        <div class="flex justify-between"><dt class="text-muted">{{ __('theme::checkout.shipping') }}</dt><dd class="tabular-nums text-foreground" data-vani-value="quote.shipping_fee" data-vani-amount="{{ $quote['shipping_fee']['amount'] }}">{{ $quote['shipping_fee']['amount'] === 0 ? __('theme::checkout.free') : $quote['shipping_fee']['formatted'] }}</dd></div>
        @foreach ($quote['fees'] ?? [] as $fee)
            <div class="flex justify-between"><dt class="text-muted">{{ $fee['label'] }}</dt><dd class="tabular-nums text-foreground" data-vani-value="quote.fee" data-vani-amount="{{ $fee['amount']['amount'] }}">{{ $fee['amount']['formatted'] }}</dd></div>
        @endforeach
        <div class="flex items-baseline justify-between gap-3 border-t border-border pt-4 text-lg font-medium text-primary"><dt class="text-xs tracking-[0.14em] uppercase">{{ __('theme::checkout.total') }}</dt><dd class="flex items-baseline gap-2 tabular-nums"><span class="text-[11px] font-normal tracking-[0.12em] uppercase text-muted">{{ $quote['total']['currency'] }}</span><span data-total data-vani-value="quote.total" data-vani-amount="{{ $quote['total']['amount'] }}">{{ $quote['total']['formatted'] }}</span></dd></div>
        @if ($quote['tax_included']['amount'] > 0)
            <p class="text-xs tabular-nums text-muted">{{ __('theme::checkout.tax_included_amount', ['amount' => $quote['tax_included']['formatted']]) }}</p>
        @endif
        @if ($quote['import_duties_excluded'])
            <p class="text-xs text-foreground" data-import-duties>{{ __('theme::checkout.import_duties_excluded') }}</p>
        @endif
    </dl>

    <x-vani::hook-slot name="vani.storefront.checkout.after_summary" :args="[$quote]" />
    <x-vani::hook-slot name="vani.storefront.checkout.before_submit" :args="[$quote]" />
</aside>
