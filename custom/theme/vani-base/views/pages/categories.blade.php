@extends('theme::layouts.app')

@section('title', __('theme::catalog.shop_by_category'))
@section('description', __('theme::catalog.explore_categories_intro'))

@section('content')
    <section class="vani-catalog-banner mb-8 overflow-hidden rounded-[var(--radius-theme)] bg-subtle md:mb-12" aria-labelledby="categories-title" data-listing-banner data-category-banner>
        <div class="vani-catalog-banner-copy flex flex-col items-start justify-center">
            <p class="mb-3 text-xs font-medium uppercase tracking-[0.14em] text-accent">{{ __('theme::catalog.explore_categories') }}</p>
            <h1 id="categories-title" class="vani-editorial-title">{{ __('theme::catalog.home_intro') }}</h1>
            <p class="mt-3 max-w-prose text-sm leading-relaxed text-accent sm:text-base">{{ __('theme::catalog.categories_intro') }}</p>
            <a href="#category-list" class="vani-text-link mt-3">{{ __('theme::catalog.browse_categories') }}</a>
        </div>
    </section>

    <section id="category-list" class="mb-14 scroll-mt-24" aria-labelledby="category-list-title">
        <div class="mb-5 flex items-end justify-between gap-4">
            <div>
                <p class="text-sm font-medium uppercase tracking-wide text-primary">{{ __('theme::common.categories') }}</p>
                <h2 id="category-list-title" class="mt-1 text-2xl font-semibold">{{ __('theme::catalog.shop_by_category') }}</h2>
            </div>
        </div>

        @if ($categories === [])
            <p class="rounded-[var(--radius-theme)] bg-slate-50 px-5 py-10 text-center text-slate-500">{{ __('theme::catalog.no_categories') }}</p>
        @else
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                @foreach ($categories as $category)
                    @include('theme::partials.category-card', ['category' => $category])
                @endforeach
            </div>
        @endif
    </section>

    @if ($suggestedProducts !== [])
        <section aria-labelledby="suggested-products-title" data-suggested-products>
            <div class="mb-5">
                <p class="text-sm font-medium uppercase tracking-wide text-primary">{{ __('theme::catalog.picked_for_you') }}</p>
                <h2 id="suggested-products-title" class="mt-1 text-2xl font-semibold">{{ __('theme::catalog.recommended_products') }}</h2>
            </div>
            @include('theme::partials.product-grid', ['products' => $suggestedProducts, 'stagger' => true])
        </section>
    @endif
@endsection
