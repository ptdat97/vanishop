@extends('theme::layouts.app')

@section('title', __('vani-lookbook::storefront.lookbook'))

@section('content')
    <h1 class="vani-page-title mb-8">{{ __('vani-lookbook::storefront.lookbook') }}</h1>
    @if ($lookbooks === [])
        <p class="text-sm text-muted">{{ __('vani-lookbook::storefront.no_lookbooks_yet') }}</p>
    @else
        <div class="grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-3 md:gap-x-6 md:gap-y-12">
            @foreach ($lookbooks as $lookbook)
                @include('vani-lookbook::_card', ['lookbook' => $lookbook])
            @endforeach
        </div>
        @if ($paginator->hasPages())
            <nav aria-label="{{ __('vani-lookbook::storefront.pagination') }}" class="mt-10 flex justify-between text-xs tracking-[0.12em] uppercase">
                @if ($paginator->previousPageUrl())<a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="vani-text-link gap-2"><x-theme::icon name="arrow-left" class="size-4 shrink-0" />{{ __('vani-lookbook::storefront.previous') }}</a>@else<span></span>@endif
                @if ($paginator->nextPageUrl())<a href="{{ $paginator->nextPageUrl() }}" rel="next" class="vani-text-link gap-2">{{ __('vani-lookbook::storefront.next') }}<x-theme::icon name="arrow-right" class="size-4 shrink-0" /></a>@endif
            </nav>
        @endif
    @endif
@endsection
