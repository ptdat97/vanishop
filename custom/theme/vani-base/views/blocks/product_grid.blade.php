<section class="mb-12 md:mb-16" data-block="product_grid">
    @if ($title !== '')<h2 data-vani-motion="rise" class="vani-section-title mb-5 border-b border-border pb-3">{{ $title }}</h2>@endif
    @include('theme::partials.product-grid', ['products' => $products, 'stagger' => true])
</section>
