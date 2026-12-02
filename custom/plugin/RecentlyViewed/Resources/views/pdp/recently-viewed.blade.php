<section class="mt-12" hidden data-vani-recently-viewed data-product-id="{{ $productId }}"
         data-view-url="{{ route('api.storefront.v1.products.views') }}" data-products-url="{{ route('api.storefront.v1.products.index') }}" data-locale="{{ app()->getLocale() }}"
         data-product-url="{{ vani_route('storefront.product', '__slug__') }}">
    <h2 class="mb-4 text-lg font-medium">{{ __('vani-recently-viewed::storefront.recently_viewed_products') }}</h2>
    <div class="grid grid-cols-2 gap-6 md:grid-cols-6" data-vani-recently-viewed-list></div>
</section>
