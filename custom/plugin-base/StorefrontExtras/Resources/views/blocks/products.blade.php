<section class="mb-16 md:mb-24" data-block="extras_products">
    @include('theme::partials.section-heading', ['title' => $title])
    @include('theme::partials.product-grid', ['products' => $products])
</section>
