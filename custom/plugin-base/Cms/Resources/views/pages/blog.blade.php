@extends('theme::layouts.app')

@section('title', $category['meta_title'] ?? __('vani-cms::storefront.news'))
@if ($category['meta_description'] ?? null)
    @section('description', $category['meta_description'])
@endif

@section('content')
    <h1 class="vani-page-title mb-3">{{ $category['name'] ?? __('vani-cms::storefront.news') }}</h1>
    @if (! empty($category['description_html']))
        <div class="vani-prose mb-5 text-muted">{!! $category['description_html'] !!}</div>
    @elseif ($category['description'] ?? null)
        <p class="mb-5 text-muted">{{ $category['description'] }}</p>
    @endif
    {{-- Chuyên mục (1.4.0): chỉ chuyên mục có bài công khai. --}}
    @if (($categories ?? []) !== [])
        <nav aria-label="{{ __('vani-cms::storefront.categories') }}" class="mb-8 flex flex-wrap gap-2 text-xs tracking-[0.12em] uppercase" data-cms-categories>
            <a href="{{ vani_route('storefront.p.vani-cms.blog') }}" @class(['inline-flex min-h-11 items-center rounded-[var(--radius-theme)] border px-4 py-1.5 transition-colors', 'border-primary bg-primary font-semibold text-surface' => $category === null, 'border-border text-muted hover:border-primary hover:text-primary' => $category !== null])>{{ __('vani-cms::storefront.all') }}</a>
            @foreach ($categories as $item)
                <a href="{{ $item['url'] }}" @class(['inline-flex min-h-11 items-center rounded-[var(--radius-theme)] border px-4 py-1.5 transition-colors', 'border-primary bg-primary font-semibold text-surface' => ($category['slug'] ?? null) === $item['slug'], 'border-border text-muted hover:border-primary hover:text-primary' => ($category['slug'] ?? null) !== $item['slug']])>{{ $item['name'] }}</a>
            @endforeach
        </nav>
    @endif
    @if ($posts === [])
        <p class="text-sm text-muted">{{ __('vani-cms::storefront.no_posts_yet') }}</p>
    @else
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($posts as $post)
                @include('vani-cms::_post-card', ['post' => $post])
            @endforeach
        </div>
        @if ($paginator->hasPages())
            <nav aria-label="{{ __('vani-cms::storefront.pagination') }}" class="mt-10 flex justify-between text-xs tracking-[0.12em] uppercase">
                @if ($paginator->previousPageUrl())<a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="vani-text-link gap-2"><x-theme::icon name="arrow-left" class="size-4 shrink-0" />{{ __('vani-cms::storefront.newer') }}</a>@else<span></span>@endif
                @if ($paginator->nextPageUrl())<a href="{{ $paginator->nextPageUrl() }}" rel="next" class="vani-text-link gap-2">{{ __('vani-cms::storefront.older') }}<x-theme::icon name="arrow-right" class="size-4 shrink-0" /></a>@endif
            </nav>
        @endif
    @endif
@endsection
