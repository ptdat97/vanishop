@extends('theme::layouts.app')

{{-- Sản phẩm đã ngừng bán (HTTP 410, L44): $name, $categoryUrl (null nếu không còn danh mục), $suggestedProducts. --}}
@section('title', __('theme::product.product_no_longer_available'))

@section('content')
    <div class="mb-10 rounded-[var(--radius-theme)] border border-border bg-subtle p-8 text-center" data-product-gone>
        <h1 class="vani-page-title">{{ __('theme::product.product_no_longer_available') }}</h1>
        <p class="mt-2 text-muted">{{ __('theme::product.no_longer_sold', ['name' => $name]) }}</p>
        <x-theme::button :href="$categoryUrl ?? vani_route('storefront.search')" class="mt-4">
            {{ $categoryUrl ? __('theme::product.browse_category') : __('theme::product.browse_all_products') }}
        </x-theme::button>
    </div>
    @if ($suggestedProducts !== [])
        <h2 class="vani-section-title mb-5">{{ __('theme::product.may_also_like') }}</h2>
        @include('theme::partials.product-grid', ['products' => $suggestedProducts, 'stagger' => true])
    @endif
@endsection
