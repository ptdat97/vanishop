@if ($products !== [])
    <section @class(['mb-16 md:mb-24', 'vani-panel vani-bleed rounded-none' => $tone !== 'plain']) data-tone="{{ $tone }}" data-layout="{{ $layout }}" data-block="extras_product_rail">
        @include('theme::partials.section-heading', ['title' => $title, 'overline' => $overline, 'links' => $links])
        @if ($layout === 'rail')
            @include('theme::partials.product-rail', ['products' => $products, 'label' => $title !== '' ? $title : __('vani-storefront-extras::texts.product_rail_block.product_rail')])
        @else
            @include('theme::partials.product-grid', ['products' => $products, 'layout' => null, 'featured' => $layout === 'mosaic'])
        @endif
    </section>
@endif
