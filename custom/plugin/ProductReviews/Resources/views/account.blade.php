@extends('theme::layouts.app')

@section('title', __('vani-product-reviews::storefront.menu'))

@section('content')
    <x-theme::account-layout>
        <x-theme::page-title :title="__('vani-product-reviews::storefront.menu')" />
        @if ($pending === [] && $reviewed === [])
            <x-theme::empty-state :message="__('vani-product-reviews::storefront.nothing_to_review')" />
        @endif
        @foreach (['waiting' => $pending, 'written' => $reviewed] as $section => $items)
            @if ($items !== [])
                <h2 class="vani-panel-title mt-6 text-primary">{{ __('vani-product-reviews::storefront.'.$section) }}</h2>
                <ul class="divide-y divide-border">
                    @foreach ($items as $item)
                        @include('vani-product-reviews::item', ['open' => false])
                    @endforeach
                </ul>
            @endif
        @endforeach
    </x-theme::account-layout>
    @if ($scriptSrc !== '')
        <script src="{{ $scriptSrc }}" defer data-vani-product-reviews-script></script>
    @endif
@endsection
