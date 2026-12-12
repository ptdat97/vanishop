@use('Modules\Shared\Support\LocalizedUrls')
@extends('theme::layouts.app')

@section('title', __('theme::errors.bad_request.title'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    <x-theme::error-state :code="400" :title="__('theme::errors.bad_request.title')" :message="__('theme::errors.bad_request.message')">
        <x-slot:icon><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="9" x2="15" y1="15" y2="9"/></svg></x-slot:icon>
        <x-theme::button variant="primary" :href="LocalizedUrls::route('storefront.home')">{{ __('theme::errors.back_home') }}</x-theme::button>
        <x-theme::button variant="secondary" :href="LocalizedUrls::route('storefront.search')">{{ __('theme::errors.browse_products') }}</x-theme::button>
    </x-theme::error-state>
@endsection
