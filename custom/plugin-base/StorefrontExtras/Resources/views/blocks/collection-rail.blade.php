@if ($collections !== [])
    <section class="mb-16 md:mb-24" data-block="extras_collection_rail">
        @include('vani-storefront-extras::styles')
        @include('theme::partials.section-heading', ['title' => $title, 'links' => $links])
        <div class="vani-rail extras-wide-rail" data-vani-rail>
            <div class="vani-rail-track" data-rail-track tabindex="0" role="region" aria-label="{{ $title !== '' ? $title : __('vani-storefront-extras::texts.collection_rail_block.collection_rail') }}">
                @foreach ($collections as $collection)
                    <div class="extras-media extras-portrait">
                        @include('vani-storefront-extras::media', ['image' => $collection['image'], 'mobile' => $collection['image_mobile'], 'layout' => [null, 3, 1]])
                        <div class="extras-caption">
                            <h3 class="extras-tile-title"><a class="extras-cover-link" href="{{ vani_route('storefront.collection', $collection['slug']) }}">{{ $collection['name'] }}</a></h3>
                        </div>
                    </div>
                @endforeach
            </div>
            @include('theme::partials.rail-controls')
        </div>
    </section>
@endif
