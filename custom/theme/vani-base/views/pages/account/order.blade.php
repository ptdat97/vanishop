@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::common.order_title', ['number' => $order['number']]))

@section('content')
    <div class="grid gap-8 md:grid-cols-[12rem_1fr]">
        @include('theme::partials.account-menu')
        <section>
            <h1 class="mb-2 text-2xl font-semibold">{{ __('theme::common.order_title', ['number' => $order['number']]) }}</h1>
            <p class="mb-6 text-sm text-slate-500">{{ $order['placed_at_label'] }} · {{ $order['status']['label'] ?? $order['order_status'] }}</p>
            <x-vani::hook-slot name="vani.storefront.order.before_summary" :args="[$order]" />
            @include('theme::partials.order-summary')
            <x-vani::hook-slot name="vani.storefront.account.order_detail" :args="[$order]" />
            @include('theme::partials.order-receipt')
            @include('theme::partials.order-returns')

            @if ($order['can_cancel'])
                <form action="{{ vani_route('storefront.account.order.cancel', $order['id']) }}" method="post" class="mt-8 grid max-w-lg gap-3">
                    @csrf
                    <x-theme::field for="reason_code" :label="__('theme::account.cancellation_reason')">
                        <x-theme::select id="reason_code" name="reason_code" required>
                            <option value="">{{ __('theme::account.choose_cancellation_reason') }}</option>
                            @foreach ($cancellationReasons as $code => $label)
                                <option value="{{ $code }}" @selected(old('reason_code') === $code)>{{ $label }}</option>
                            @endforeach
                        </x-theme::select>
                    </x-theme::field>
                    <x-theme::field for="reason" :label="__('theme::account.cancellation_note')">
                        <x-theme::textarea id="reason" name="reason" rows="2" maxlength="255">{{ old('reason') }}</x-theme::textarea>
                    </x-theme::field>
                    <x-theme::button type="submit" variant="danger" class="justify-self-start">{{ __('theme::account.cancel_order') }}</x-theme::button>
                </form>
            @endif
        </section>
    </div>
@endsection
