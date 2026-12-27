@if ($stories !== [])
    <section @class(['mb-16 md:mb-24', 'vani-panel' => $tone !== 'plain']) data-tone="{{ $tone }}" data-block="extras_story_grid">
        @include('vani-storefront-extras::styles')
        @include('theme::partials.section-heading', ['title' => $title, 'overline' => $overline, 'links' => $links])
        @if ($layout === 'rail')
            <div class="vani-rail extras-wide-rail" data-vani-rail>
                <div class="vani-rail-track" data-rail-track tabindex="0" role="region" aria-label="{{ $title !== '' ? $title : __('vani-storefront-extras::texts.story_grid_block.story_grid') }}">
                    @foreach ($stories as $story)
                        @include('vani-storefront-extras::story', ['class' => 'extras-portrait', 'imageLayout' => [null, 3, 1]])
                    @endforeach
                </div>
                @include('theme::partials.rail-controls')
            </div>
        @else
            <div class="extras-mosaic" data-count="{{ count($stories) }}">
                @foreach ($stories as $story)
                    @include('vani-storefront-extras::story', ['class' => '', 'imageLayout' => $loop->first ? [null, 2, 1] : [null, 4, 2]])
                @endforeach
            </div>
        @endif
    </section>
@endif
