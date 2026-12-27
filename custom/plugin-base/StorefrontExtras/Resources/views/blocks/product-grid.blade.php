@if ($products !== [])
    <section class="mb-16 md:mb-24" data-layout="{{ $layout }}" data-block="product_grid">
        @include('theme::partials.section-heading', ['title' => $title])
        @include('theme::partials.product-set', ['products' => $products, 'layout' => $layout, 'label' => $title !== '' ? $title : __('vani-storefront-extras::texts.product_grid_block.product_grid')])
    </section>
@endif
