@use('Modules\Shared\Support\LocalizedUrls')
@extends('theme::layouts.app')

@section('title', __('theme::errors.forbidden.title'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    <x-theme::error-state :code="403" :title="__('theme::errors.forbidden.title')" :message="__('theme::errors.forbidden.message')">
        <x-slot:icon><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m14.5 9.5-5 5"/><path d="m9.5 9.5 5 5"/></svg></x-slot:icon>
        <x-theme::button variant="primary" :href="LocalizedUrls::route('storefront.home')">{{ __('theme::errors.back_home') }}</x-theme::button>
        <x-theme::button variant="secondary" :href="LocalizedUrls::route('storefront.search')">{{ __('theme::errors.browse_products') }}</x-theme::button>
    </x-theme::error-state>
@endsection
