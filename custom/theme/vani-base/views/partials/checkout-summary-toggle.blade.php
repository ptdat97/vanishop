{{-- Điện thoại (dưới lg): nút mở/đóng khung tóm tắt đơn, kèm tổng — checkout.js; không JS thì tóm tắt luôn hiện. --}}
<button type="button" class="vani-checkout-toggle flex w-full items-center justify-between gap-3 border-b border-border bg-subtle px-4 py-4 text-sm lg:hidden" aria-controls="checkout-summary" aria-expanded="false" data-checkout-summary-toggle>
    <span class="flex items-center gap-2 font-medium text-primary">
        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
        <span data-show>{{ __('theme::checkout.show_summary') }}</span><span data-hide hidden>{{ __('theme::checkout.hide_summary') }}</span>
        <svg class="size-4 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg>
    </span>
    <span class="text-base font-semibold" data-total>{{ $quote['total']['formatted'] }}</span>
</button>
