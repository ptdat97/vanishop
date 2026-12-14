@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::common.account'))

@section('content')
    <x-theme::account-layout>
        <x-theme::page-title :title="$customer->fullName ? __('theme::account.hello_name', ['name' => $customer->fullName]) : __('theme::account.hello')">
            {{ vani_phone($customer->phone) }}@if ($customer->email) · {{ $customer->email }}@endif
        </x-theme::page-title>
        <x-vani::hook-slot name="vani.storefront.account.dashboard" :args="[$customer]" />

        <h2 class="vani-panel-title mb-4 mt-8">{{ __('theme::account.recent_orders') }}</h2>
        @include('theme::pages.account._order-list', ['orders' => $recentOrders])
    </x-theme::account-layout>
@endsection
