{{--
    Nội dung popup mã giảm giá ở checkout (0.5.196). Nằm trong form checkout: "Áp dụng" là submit action=quote (tính lại báo
    giá), "Bỏ mã" là submit voucher_remove (formnovalidate). Ví mã của plugin qua slot vani.storefront.voucher.picker.
    $vouchers: null | {codes: [{code, discount, message}], can_add}.
--}}
<div class="space-y-4 overflow-y-auto p-4 text-sm">
    @if ($vouchers['can_add'] ?? true)
        <div class="flex gap-2">
            <label for="voucher_code" class="sr-only">{{ __('theme::common.discount_code') }}</label>
            <input id="voucher_code" name="voucher_code" value="{{ old('voucher_code') }}" autocomplete="off" placeholder="{{ __('theme::cart.voucher_placeholder') }}" class="vani-checkout-input min-w-0 flex-1">
            <x-theme::button type="submit" name="action" value="quote" formnovalidate>{{ __('theme::common.apply') }}</x-theme::button>
        </div>
    @else
        <p class="text-muted" data-voucher-full>{{ __('theme::cart.voucher_full') }}</p>
    @endif
    <x-theme::error name="voucher_code" data-voucher-error />

    @if (($vouchers['codes'] ?? []) !== [])
        <section class="space-y-2">
            <h3 class="vani-panel-title">{{ __('theme::cart.voucher_applied') }}</h3>
            @foreach ($vouchers['codes'] as $attached)
                <div class="flex items-center justify-between gap-2 rounded-[var(--radius-theme)] border px-3 py-2 {{ $attached['message'] ? 'border-danger/60' : 'border-olive/50 bg-olive/5' }}" data-checkout-voucher="{{ $attached['code'] }}">
                    <span><span class="font-mono font-medium">{{ $attached['code'] }}</span>
                        @if ($attached['discount']['amount'] > 0)<span class="tabular-nums text-olive">−{{ $attached['discount']['formatted'] }}</span>@endif
                        @if ($attached['message'])<span class="block text-xs text-danger">{{ $attached['message'] }}</span>@endif
                    </span>
                    <button type="submit" name="voucher_remove" value="{{ $attached['code'] }}" formnovalidate class="vani-text-link min-h-9 shrink-0 text-xs text-muted">{{ __('theme::cart.remove_code') }}</button>
                </div>
            @endforeach
        </section>
    @endif

    <x-vani::hook-slot name="vani.storefront.voucher.picker" :args="['checkout']" />
</div>
