@if ($products !== [])
    <section @class(['mb-16 md:mb-24 extras-bleed rounded-none', 'vani-panel' => $tone !== 'plain']) data-tone="{{ $tone }}" data-block="extras_product_rail">
        @include('theme::partials.section-heading', ['title' => $title, 'overline' => $overline, 'links' => $links])
        @include('theme::partials.product-rail', ['products' => $products, 'label' => $title !== '' ? $title : __('vani-storefront-extras::texts.product_rail_block.product_rail')])
    </section>
@endif
