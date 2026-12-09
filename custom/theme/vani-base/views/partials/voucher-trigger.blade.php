{{--
    Dòng gọn mở popup mã giảm giá (0.5.196) — giỏ, giỏ mini, checkout. Bấm → mở modal $dialogId (data-vani-modal-open).
    $dialogId: string · $codes: list<{code, discount, message?}> mã đang gắn.
--}}
<button type="button" class="flex w-full items-center justify-between gap-3 rounded-md border border-border bg-white px-3 py-2.5 text-start text-sm hover:bg-slate-50"
        data-vani-modal-open="{{ $dialogId }}" aria-haspopup="dialog" data-voucher-trigger>
    <span class="flex min-w-0 items-center gap-2">
        <svg class="size-4 shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M3 9a2 2 0 0 0 0 4v4a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1v-4a2 2 0 0 0 0-4V5a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1z" transform="translate(0 1)"/><path d="M15 5v14" stroke-dasharray="2 2"/></svg>
        <span class="shrink-0 font-medium">{{ __('theme::common.discount_code') }}</span>
        @foreach ($codes as $attached)
            <span class="truncate rounded border border-dashed px-1.5 py-0.5 font-mono text-xs {{ ($attached['message'] ?? null) ? 'border-red-400 text-red-600' : 'border-emerald-500 text-emerald-700' }}" data-voucher-chip="{{ $attached['code'] }}">{{ $attached['code'] }}</span>
        @endforeach
    </span>
    <span class="flex shrink-0 items-center gap-1 text-slate-500">
        {{ $codes === [] ? __('theme::cart.voucher_choose') : __('theme::cart.voucher_change') }}
        <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.2 14.8a.75.75 0 0 1 0-1.06L10.94 10 7.2 6.26a.75.75 0 1 1 1.06-1.06l4.27 4.27a.75.75 0 0 1 0 1.06l-4.27 4.27a.75.75 0 0 1-1.06 0Z" clip-rule="evenodd"/></svg>
    </span>
</button>
