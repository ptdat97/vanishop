@extends('theme::layouts.app')

@section('title', __('theme::catalog.shop_by_collection'))
@section('description', __('theme::catalog.collections_intro'))

@section('content')
    {{-- Đầu trang: plugin trả nội dung ở slot collections.header (vd. banner) thì thay phần đầu mặc định của theme. --}}
    <x-vani::hook-slot name="vani.storefront.collections.header" :args="[$collections]">
        @include('theme::partials.page-header', ['titleId' => 'collections-title', 'heading' => __('theme::catalog.collections_heading'), 'intro' => __('theme::catalog.collections_intro')])
    </x-vani::hook-slot>

    <section id="collection-list" class="mb-14 scroll-mt-24" aria-labelledby="collection-list-title">
        <div class="mb-5 flex items-end justify-between gap-4">
            <div>
                <p class="vani-overline text-muted">{{ __('theme::common.collections') }}</p>
                <h2 id="collection-list-title" class="vani-section-title mt-2">{{ __('theme::catalog.shop_by_collection') }}</h2>
            </div>
        </div>

        @if ($collections === [])
            <x-theme::empty-state :message="__('theme::catalog.no_collections')" />
        @else
            <div class="grid gap-x-4 gap-y-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($collections as $collection)
                    @include('theme::partials.collection-card', ['collection' => $collection])
                @endforeach
            </div>
        @endif
    </section>

    @if ($suggestedProducts !== [])
        <section aria-labelledby="suggested-products-title" data-suggested-products>
            <div class="mb-5">
                <p class="vani-overline text-muted">{{ __('theme::catalog.picked_for_you') }}</p>
                <h2 id="suggested-products-title" class="vani-section-title mt-2">{{ __('theme::catalog.recommended_products') }}</h2>
            </div>
            @include('theme::partials.product-grid', ['products' => $suggestedProducts, 'stagger' => true])
        </section>
    @endif
@endsection
