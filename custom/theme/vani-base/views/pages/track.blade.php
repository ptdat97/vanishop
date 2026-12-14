@extends('theme::layouts.app')

@section('title', __('theme::common.track_order'))

@section('content')
    <x-theme::page-title :title="__('theme::common.track_order')" />
    <form action="{{ vani_route('storefront.track.search') }}" method="post" class="mb-8 grid max-w-xl gap-3 sm:grid-cols-[1fr_1fr_auto]">
        @csrf
        <x-theme::field for="number" :label="__('theme::order.order_number')">
            <x-theme::input id="number" name="number" value="{{ old('number', request('number')) }}" required />
        </x-theme::field>
        <x-theme::field for="track-phone" :label="__('theme::order.track_phone_hint')">
            <x-theme::input id="track-phone" name="phone" type="tel" required />
        </x-theme::field>
        <x-theme::button type="submit" class="self-end">{{ __('theme::order.look_up') }}</x-theme::button>
    </form>

    @if (! empty($notFound))
        <p role="alert" class="text-sm text-red-600">{{ __('theme::order.track_not_found') }}</p>
    @elseif ($order)
        <div class="mb-3 flex flex-wrap items-baseline gap-x-4 gap-y-1">
            <h2 class="vani-panel-title">{{ __('theme::common.order_title', ['number' => $order['number']]) }}</h2>
            <p class="text-sm text-slate-600">{{ $order['status']['label'] ?? $order['order_status'] }}</p>
        </div>
        @include('theme::partials.order-summary')
        <x-vani::hook-slot name="vani.storefront.track.after_order" :args="[$order]" />
    @endif
@endsection
