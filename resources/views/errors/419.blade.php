@extends('theme::layouts.app')

@section('title', __('theme::errors.session_expired.title'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    @include('theme::partials.error-state', [
        'code' => 419,
        'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2h4"/><path d="M12 14v-4"/><path d="M4 13a8 8 0 0 1 8-7 8 8 0 1 1-5.3 14L4 17.6"/><path d="M9 17H4v5"/></svg>',
        'title' => __('theme::errors.session_expired.title'),
        'message' => __('theme::errors.session_expired.message'),
        'primaryUrl' => url()->current(),
        'primaryLabel' => __('theme::errors.reload'),
        'secondaryUrl' => vani_route('storefront.home'),
        'secondaryLabel' => __('theme::errors.back_home'),
    ])
@endsection
