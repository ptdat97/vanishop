@if ($collections !== [])
    <section class="mb-16 md:mb-24" data-block="extras_collection_rail">
        @include('vani-storefront-extras::styles')
        @include('theme::partials.section-heading', ['title' => $title, 'links' => $links])
        @include('theme::partials.image-tiles', ['items' => $collections, 'itemView' => 'vani-storefront-extras::collection', 'label' => $title !== '' ? $title : __('vani-storefront-extras::texts.collection_rail_block.collection_rail')])
    </section>
@endif
