@use('Modules\Shared\Support\LocalizedUrls')
@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.my_orders'))

@section('content')
    <x-theme::account-layout>
        <x-theme::page-title :title="__('theme::common.orders')" />
        @include('theme::pages.account._order-list', ['orders' => $orders])
        @if ($pages > 1)
            <nav class="mt-6 flex gap-2 text-sm" aria-label="{{ __('theme::common.pagination') }}">
                @for ($i = 1; $i <= $pages; $i++)
                    <a href="{{ LocalizedUrls::route('storefront.account.orders', ['page' => $i]) }}" @class(['rounded border px-3 py-1', 'border-primary font-semibold' => $i === $page])>{{ $i }}</a>
                @endfor
            </nav>
        @endif
    </x-theme::account-layout>
@endsection
