{{-- Điện thoại (dưới lg): <summary> của khung tóm tắt <details data-checkout-summary-panel>, kèm tổng — mở / đóng không cần JS. Máy tính: ẩn, khung luôn mở (css/app.css). --}}
<summary class="vani-checkout-toggle vani-summary min-h-11 w-full border-b border-border bg-background focus-visible:-outline-offset-2 px-4 py-4" data-checkout-summary-toggle>
    <span class="vani-overline flex min-w-0 items-center gap-2 text-primary">
        <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
        <span data-show>{{ __('theme::checkout.show_summary') }}</span><span data-hide>{{ __('theme::checkout.hide_summary') }}</span>
        <svg class="size-4 shrink-0 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg>
    </span>
    <span class="shrink-0 text-base font-medium tabular-nums" data-total>{{ $quote['total']['formatted'] }}</span>
</summary>
