{{-- $order: OrderPresenter::present --}}
<ul class="divide-y divide-border border-b border-border text-sm">
    @foreach ($order['lines'] as $line)
        <li class="flex items-start gap-4 py-3.5">
            @if ($line['image_url'] ?? null)
                <img src="{{ $line['image_url'] }}" alt="" width="64" height="64" loading="lazy" class="size-16 shrink-0 rounded-[var(--radius-theme)] bg-subtle object-cover">
            @endif
            <div class="min-w-0 flex-1">{{ $line['name'] }}@if (($line['variant_label'] ?? '') !== '') <span class="text-muted">({{ $line['variant_label'] }})</span>@endif <span class="tabular-nums text-muted">× {{ $line['quantity'] }}</span>
                @include('theme::partials.line-options', ['options' => $line['options']])
                @include('theme::partials.line-components', ['components' => $line['components']])
            </div>
            <span class="shrink-0 tabular-nums text-foreground">{{ $line['total']['formatted'] ?? '' }}</span>
        </li>
    @endforeach
</ul>
{{-- $deliveryLines: có ở trang đơn và trang đơn trong tài khoản; trang tra cứu không in người nhận, địa chỉ. --}}
<div class="flex flex-col gap-8 pt-5 text-sm md:flex-row-reverse md:justify-between">
<dl class="w-full space-y-1.5 md:max-w-xs">
    @php($pricing = $order['pricing'] ?? null)
    @if ($pricing !== null && $pricing['markdown']['amount'] > 0)
        <div class="flex justify-between text-muted"><dt>{{ __('theme::checkout.list_price') }}</dt><dd class="tabular-nums" data-vani-value="order.pricing.list_amount" data-vani-amount="{{ $pricing['list_amount']['amount'] }}">{{ $pricing['list_amount']['formatted'] }}</dd></div>
        <div class="flex justify-between text-muted"><dt>{{ __('theme::checkout.sale_discount') }}</dt><dd class="tabular-nums" data-vani-value="order.pricing.markdown" data-vani-amount="{{ $pricing['markdown']['amount'] }}">-{{ $pricing['markdown']['formatted'] }}</dd></div>
    @endif
    <div class="flex justify-between"><dt class="text-muted">{{ __('theme::checkout.subtotal') }}</dt><dd class="tabular-nums" data-vani-value="order.subtotal" data-vani-amount="{{ $order['subtotal']['amount'] }}">{{ $order['subtotal']['formatted'] }}</dd></div>
    @if ($pricing !== null)
        @if ($pricing['promotion_discount']['amount'] > 0)
            <div class="flex justify-between text-olive"><dt>{{ __('theme::checkout.promotion') }}</dt><dd class="tabular-nums" data-vani-value="order.pricing.promotion_discount" data-vani-amount="{{ $pricing['promotion_discount']['amount'] }}">-{{ $pricing['promotion_discount']['formatted'] }}</dd></div>
        @endif
        @if ($pricing['voucher_discount']['amount'] > 0)
            <div class="flex justify-between text-olive"><dt>{{ __('theme::common.discount_code') }} @if ($pricing['vouchers'])<span class="font-mono text-xs">({{ implode(', ', $pricing['vouchers']) }})</span>@endif</dt><dd class="tabular-nums" data-vani-value="order.pricing.voucher_discount" data-vani-amount="{{ $pricing['voucher_discount']['amount'] }}">-{{ $pricing['voucher_discount']['formatted'] }}</dd></div>
        @endif
        @if ($pricing['other_discount']['amount'] > 0)
            <div class="flex justify-between text-olive"><dt>{{ __('theme::checkout.other_discount') }}</dt><dd class="tabular-nums" data-vani-value="order.pricing.other_discount" data-vani-amount="{{ $pricing['other_discount']['amount'] }}">-{{ $pricing['other_discount']['formatted'] }}</dd></div>
        @endif
    @elseif ($order['discount']['amount'] > 0)
        <div class="flex justify-between text-olive"><dt>{{ __('theme::common.discount') }}</dt><dd class="tabular-nums" data-vani-value="order.discount" data-vani-amount="{{ $order['discount']['amount'] }}">-{{ $order['discount']['formatted'] }}</dd></div>
    @endif
    <div class="flex justify-between"><dt class="text-muted">{{ __('theme::checkout.shipping') }}</dt><dd class="tabular-nums" data-vani-value="order.shipping_fee" data-vani-amount="{{ $order['shipping_fee']['amount'] }}">{{ $order['shipping_fee']['amount'] === 0 ? __('theme::checkout.free') : $order['shipping_fee']['formatted'] }}</dd></div>
    @foreach ($order['fees'] ?? [] as $fee)
        <div class="flex justify-between"><dt class="text-muted">{{ $fee['label'] }}</dt><dd class="tabular-nums" data-vani-value="order.fee" data-vani-amount="{{ $fee['amount']['amount'] }}">{{ $fee['amount']['formatted'] }}</dd></div>
    @endforeach
    <div class="flex justify-between border-t border-border pt-2.5 text-base font-medium text-primary"><dt>{{ __('theme::checkout.total') }}</dt><dd class="tabular-nums" data-vani-value="order.total" data-vani-amount="{{ $order['total']['amount'] }}">{{ $order['total']['formatted'] }}</dd></div>
    @if ($order['tax_included']['amount'] > 0)
        <div class="text-xs text-muted"><dt class="sr-only">{{ __('theme::order.tax') }}</dt><dd class="tabular-nums" data-vani-value="order.tax_included" data-vani-amount="{{ $order['tax_included']['amount'] }}">{{ __('theme::checkout.tax_included_amount', ['amount' => $order['tax_included']['formatted']]) }}</dd></div>
    @endif
    @if ($order['payment_method_label'] !== null)
        <div class="flex justify-between gap-4 pt-1.5" data-order-payment-method><dt class="shrink-0 text-muted">{{ __('theme::order.payment_method') }}</dt><dd class="text-right">{{ $order['payment_method_label'] }}</dd></div>
    @endif
    @if ($order['due_on_delivery']['amount'] > 0 && $order['due_on_delivery']['amount'] !== $order['total']['amount'])
        <div class="flex justify-between font-medium"><dt>{{ __('theme::checkout.due_on_delivery') }}</dt><dd class="tabular-nums" data-vani-value="order.due_on_delivery" data-vani-amount="{{ $order['due_on_delivery']['amount'] }}">{{ $order['due_on_delivery']['formatted'] }}</dd></div>
    @endif
</dl>
@isset($deliveryLines)
    @include('theme::partials.order-delivery')
@endisset
</div>
@if ($order['import_duties_excluded'])
    <p class="ml-auto mt-3 max-w-xs text-xs text-muted" data-import-duties>{{ __('theme::checkout.import_duties_excluded') }}</p>
@endif
