@extends('theme::layouts.app')

@section('title', __('theme::errors.unauthorized.title'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    @include('theme::partials.error-state', [
        'code' => 401,
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m10 17 5-5-5-5"/><path d="M15 12H3"/><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/></svg>',
        'title' => __('theme::errors.unauthorized.title'),
        'message' => __('theme::errors.unauthorized.message'),
        'primaryUrl' => vani_route('storefront.account.login'),
        'primaryLabel' => __('theme::errors.sign_in'),
        'secondaryUrl' => vani_route('storefront.home'),
        'secondaryLabel' => __('theme::errors.back_home'),
    ])
@endsection
