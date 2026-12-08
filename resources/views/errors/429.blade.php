@extends('theme::layouts.app')

@section('title', __('theme::errors.too_many.title'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    @include('theme::partials.error-state', [
        'code' => 429,
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m12 14 4-4"/><path d="M3.34 19a10 10 0 1 1 17.32 0"/></svg>',
        'title' => __('theme::errors.too_many.title'),
        'message' => __('theme::errors.too_many.message'),
        'primaryUrl' => vani_route('storefront.home'),
        'primaryLabel' => __('theme::errors.back_home'),
        'secondaryUrl' => vani_route('storefront.search'),
        'secondaryLabel' => __('theme::errors.browse_products'),
    ])
@endsection
