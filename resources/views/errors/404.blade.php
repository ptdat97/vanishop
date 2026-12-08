@extends('theme::layouts.app')

@section('title', __('theme::errors.not_found.title'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    @include('theme::partials.error-state', [
        'code' => 404,
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m13.5 8.5-5 5"/><path d="m8.5 8.5 5 5"/><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>',
        'title' => __('theme::errors.not_found.title'),
        'message' => __('theme::errors.not_found.message'),
        'primaryUrl' => vani_route('storefront.home'),
        'primaryLabel' => __('theme::errors.back_home'),
        'secondaryUrl' => vani_route('storefront.search'),
        'secondaryLabel' => __('theme::errors.browse_products'),
    ])
@endsection
