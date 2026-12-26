@extends('theme::layouts.app')
@section('bottom_nav', 'search')

@section('title', $query === '' ? __('theme::catalog.all_products') : __('theme::catalog.search_query', ['query' => $query]))

@section('content')
    <x-theme::page-title :title="$query === '' ? __('theme::catalog.all_products') : __('theme::catalog.results_query', ['query' => $query])" />
    @if ($query === '' && ($popularSearches ?? []) !== [])
        <nav aria-label="{{ __('theme::catalog.popular_searches') }}" class="mb-6 flex flex-wrap items-center gap-2 text-sm" data-vani-popular-searches>
            <span class="vani-overline text-muted">{{ __('theme::catalog.popular_searches') }}:</span>
            @foreach ($popularSearches as $term)
                <a href="{{ vani_route('storefront.search', ['q' => $term]) }}" class="inline-flex min-h-11 items-center rounded-[var(--radius-theme)] bg-subtle px-3.5 py-1.5 text-xs tracking-[0.12em] uppercase text-foreground transition-colors hover:bg-border">{{ $term }}</a>
            @endforeach
        </nav>
    @endif
    @if ($query !== '')
        <span hidden data-vani-search-term="{{ $query }}" data-url="{{ route('api.storefront.v1.search.terms') }}"></span>
    @endif
    @include('theme::partials.listing')
@endsection
