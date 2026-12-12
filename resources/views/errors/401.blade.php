@use('Modules\Shared\Support\LocalizedUrls')
@extends('theme::layouts.app')

@section('title', __('theme::errors.unauthorized.title'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    <x-theme::error-state :code="401" :title="__('theme::errors.unauthorized.title')" :message="__('theme::errors.unauthorized.message')">
        <x-slot:icon><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m10 17 5-5-5-5"/><path d="M15 12H3"/><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/></svg></x-slot:icon>
        <x-theme::button variant="primary" :href="LocalizedUrls::route('storefront.account.login')">{{ __('theme::errors.sign_in') }}</x-theme::button>
        <x-theme::button variant="secondary" :href="LocalizedUrls::route('storefront.home')">{{ __('theme::errors.back_home') }}</x-theme::button>
    </x-theme::error-state>
@endsection
