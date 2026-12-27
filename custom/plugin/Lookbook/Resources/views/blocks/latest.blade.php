@if ($lookbooks !== [])
    <section class="mb-16 md:mb-24" data-block="lookbook_latest">
        @include('theme::partials.section-heading', [
            'title' => $title !== '' ? $title : __('vani-lookbook::storefront.lookbook'),
            'links' => [['label' => __('vani-lookbook::storefront.see_all'), 'url' => vani_route('storefront.p.vani-lookbook.index')]],
        ])
        @if ($style === 'circle')
            <div class="vani-rail" data-vani-rail>
                <div class="vani-rail-track" style="grid-auto-columns: clamp(6.5rem, 14vw, 11rem)" data-rail-track tabindex="0" role="region" aria-label="{{ $title !== '' ? $title : __('vani-lookbook::storefront.lookbook') }}">
                    @foreach ($lookbooks as $lookbook)
                        <a href="{{ $lookbook['url'] }}" class="group block text-center text-sm text-foreground" data-lookbook-circle>
                            <span class="block overflow-hidden bg-subtle" style="aspect-ratio: 1; border-radius: 50%">
                                @if ($lookbook['cover_url'])
                                    <img src="{{ $lookbook['cover_url'] }}" alt="" width="600" height="600" loading="lazy" decoding="async" class="h-full w-full object-cover">
                                @endif
                            </span>
                            <span class="mt-2 block wrap-anywhere">{{ $lookbook['name'] }}</span>
                        </a>
                    @endforeach
                </div>
                @include('theme::partials.rail-controls')
            </div>
        @elseif ($style === 'mosaic')
            @include('vani-lookbook::_styles')
            <div class="lookbook-mosaic" data-count="{{ count($lookbooks) }}">
                @foreach ($lookbooks as $lookbook)
                    @include('vani-lookbook::_tile', ['imageLayout' => $loop->first ? [null, 2, 1] : [null, 4, 2]])
                @endforeach
            </div>
        @elseif ($style === 'rail')
            @include('vani-lookbook::_styles')
            <div class="vani-rail lookbook-rail" data-vani-rail>
                <div class="vani-rail-track" data-rail-track tabindex="0" role="region" aria-label="{{ $title !== '' ? $title : __('vani-lookbook::storefront.lookbook') }}">
                    @foreach ($lookbooks as $lookbook)
                        @include('vani-lookbook::_tile', ['imageLayout' => [null, 3, 1]])
                    @endforeach
                </div>
                @include('theme::partials.rail-controls')
            </div>
        @else
            <div class="grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-3 md:gap-x-8">
                @foreach ($lookbooks as $lookbook)
                    @include('vani-lookbook::_card', ['lookbook' => $lookbook])
                @endforeach
            </div>
        @endif
    </section>
@endif
