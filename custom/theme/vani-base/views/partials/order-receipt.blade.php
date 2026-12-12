@use('Modules\Shared\Support\LocalizedUrls')
{{-- Khách xác nhận đã nhận hàng (§3.11-1): đơn đã giao (hoặc đang giao đã lâu). Không cần JS. --}}
@php($receipt = $order['receipt'] ?? [])
@if ($receipt['confirmed_at'] ?? null)
    <x-theme::alert type="success" as="p" class="mt-6" data-order-received>
        {{ __('theme::order.received_confirmed') }} @if ($receipt['returns_waived'] ?? false){{ __('theme::order.returns_waived_order') }}@endif
    </x-theme::alert>
@elseif ($receipt['can_confirm'] ?? false)
    <form action="{{ LocalizedUrls::route('storefront.order.received', $order['id']) }}" method="post" class="mt-6 flex flex-wrap items-center gap-3 rounded-[var(--radius-theme)] border border-slate-200 p-4 text-sm" data-order-receipt>
        @csrf
        <p class="w-full">{{ __('theme::order.received_question') }}</p>
        <label class="flex items-center gap-2"><input type="checkbox" name="waive_returns" value="1"> {{ __('theme::order.returns_not_needed') }}</label>
        <x-theme::button type="submit" size="sm">{{ __('theme::order.confirm_received') }}</x-theme::button>
    </form>
@endif
