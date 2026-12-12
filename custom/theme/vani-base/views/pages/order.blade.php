@use('Modules\Shared\Support\LocalizedUrls')
@extends('theme::layouts.app')

@section('title', __('theme::common.order_title', ['number' => $order['number']]))

@section('content')
    <x-theme::page-title :title="__('theme::order.thank_you')">
        {{ __('theme::order.order_number_label') }} <strong data-order-number>{{ $order['number'] }}</strong> · <span data-vani-value="order.status" data-vani-code="{{ $order['order_status'] ?? '' }}">{{ $order['status']['label'] ?? $order['order_status'] }}</span>
    </x-theme::page-title>

    @if (($payment['status'] ?? null) === 'paid')
        <x-theme::alert type="success" as="p" class="mb-6">{{ __('theme::order.payment_received') }}</x-theme::alert>
    @elseif (($payment['retryable'] ?? false) && (($payment['action']['type'] ?? null) === 'redirect' || ($payment['status'] ?? null) === 'failed' || ($payment['action'] ?? null) === null))
        {{-- Thanh toán lại (§3.11-2): luôn qua POST để lấy link mới của cổng (link cũ có thể hết hạn); lỗi → lượt thanh toán mới. --}}
        <x-theme::alert type="warning" as="section" class="mb-6" data-payment-retry>
            <p class="mb-3">{{ ($payment['status'] ?? null) === 'failed' ? __('theme::order.payment_was_not_successful') : __('theme::order.order_awaiting_payment') }}</p>
            @if ($payment['error'] ?? null)<p class="mb-3 text-red-700">{{ $payment['error'] }}</p>@endif
            <form action="{{ LocalizedUrls::route('storefront.order.pay', $order['id']) }}" method="post">
                @csrf
                <x-theme::button type="submit">{{ ($payment['status'] ?? null) === 'failed' ? __('theme::order.try_payment_again') : __('theme::order.pay_now') }}</x-theme::button>
            </form>
        </x-theme::alert>
    @elseif (($payment['status'] ?? null) === 'pending' && ($payment['action']['type'] ?? null) === 'qr' && ! empty($payment['action']['qr']))
        <x-theme::alert type="warning" as="section" class="mb-6">
            <h2 class="mb-2 font-semibold">{{ __('theme::order.scan_pay') }}</h2>
            @if (str_starts_with($payment['action']['qr'], 'https://'))
                <img src="{{ $payment['action']['qr'] }}" alt="{{ __('theme::order.payment_qr_alt', ['number' => $order['number']]) }}" class="h-56 w-56">
            @endif
        </x-theme::alert>
    @endif

    @if (($payment['action']['instructions'] ?? null) !== null && ($payment['status'] ?? null) !== 'paid')
        <x-theme::alert type="warning" as="section" class="mb-6">
            <h2 class="mb-2 font-semibold">{{ __('theme::order.payment_instructions') }}</h2>
            <dl class="grid grid-cols-[10rem_1fr] gap-y-1">
                @foreach ($payment['action']['instructions'] as $field => $value)
                    <dt class="text-slate-600">{{ $payment['action']['instruction_labels'][$field] ?? $field }}</dt><dd class="font-medium">{{ $value }}</dd>
                @endforeach
            </dl>
        </x-theme::alert>
    @endif

    <x-vani::hook-slot name="vani.storefront.order.before_summary" :args="[$order]" />
    @include('theme::partials.order-summary')
    @include('theme::partials.order-receipt')
    @include('theme::partials.order-returns')

    <x-vani::hook-slot name="vani.storefront.order.after_summary" :args="[$order]" />
@endsection
