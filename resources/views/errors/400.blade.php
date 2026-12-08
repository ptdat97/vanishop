@extends('theme::layouts.app')

@section('title', __('theme::errors.bad_request.title'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    @include('theme::partials.error-state', [
        'code' => 400,
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="9" x2="15" y1="15" y2="9"/></svg>',
        'title' => __('theme::errors.bad_request.title'),
        'message' => __('theme::errors.bad_request.message'),
        'primaryUrl' => vani_route('storefront.home'),
        'primaryLabel' => __('theme::errors.back_home'),
        'secondaryUrl' => vani_route('storefront.search'),
        'secondaryLabel' => __('theme::errors.browse_products'),
    ])
@endsection
