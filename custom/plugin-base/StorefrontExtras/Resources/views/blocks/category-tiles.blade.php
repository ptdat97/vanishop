@if ($tiles !== [])
    <section class="mb-16 md:mb-24" data-block="extras_category_tiles">
        @include('vani-storefront-extras::styles')
        @include('theme::partials.section-heading', ['title' => $title])
        <div class="extras-tiles" data-count="{{ count($tiles) }}">
            @foreach ($tiles as $tile)
                <div class="extras-media extras-tile">
                    @include('vani-storefront-extras::media', ['image' => $tile['image'], 'mobile' => $tile['image_mobile'], 'layout' => [null, 2, 1]])
                    <div class="extras-caption">
                        <h3 class="extras-tile-title"><a class="extras-cover-link" href="{{ vani_route('storefront.category', $tile['slug']) }}">{{ $tile['name'] }}</a></h3>
                        @if ($tile['children'] !== [])
                            <ul class="extras-chips">
                                @foreach ($tile['children'] as $child)
                                    <li><a class="extras-chip" href="{{ vani_route('storefront.category', $child['slug']) }}">{{ $child['name'] }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endif
