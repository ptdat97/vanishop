@extends('theme::layouts.app')

@section('title', __('theme::errors.method_not_allowed.title'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    @include('theme::partials.error-state', [
        'code' => 405,
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M4.929 4.929 19.07 19.071"/></svg>',
        'title' => __('theme::errors.method_not_allowed.title'),
        'message' => __('theme::errors.method_not_allowed.message'),
        'primaryUrl' => vani_route('storefront.home'),
        'primaryLabel' => __('theme::errors.back_home'),
        'secondaryUrl' => vani_route('storefront.search'),
        'secondaryLabel' => __('theme::errors.browse_products'),
    ])
@endsection
