@use('Modules\Shared\Support\LocalizedUrls')
@extends('theme::layouts.app')

@section('title', __('theme::errors.not_found.title'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    <x-theme::error-state :code="404" :title="__('theme::errors.not_found.title')" :message="__('theme::errors.not_found.message')">
        <x-slot:icon><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m13.5 8.5-5 5"/><path d="m8.5 8.5 5 5"/><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg></x-slot:icon>
        <x-theme::button variant="primary" :href="LocalizedUrls::route('storefront.home')">{{ __('theme::errors.back_home') }}</x-theme::button>
        <x-theme::button variant="secondary" :href="LocalizedUrls::route('storefront.search')">{{ __('theme::errors.browse_products') }}</x-theme::button>
    </x-theme::error-state>
@endsection
