@if ($tiles !== [])
    <section class="mb-16 md:mb-24" data-block="extras_category_tiles">
        @include('vani-storefront-extras::styles')
        @include('theme::partials.section-heading', ['title' => $title])
        @include('theme::partials.image-tiles', ['items' => $tiles, 'itemView' => 'vani-storefront-extras::category', 'gridClass' => 'extras-tiles', 'label' => $title !== '' ? $title : __('vani-storefront-extras::texts.category_tiles_block.category_tiles')])
    </section>
@endif
