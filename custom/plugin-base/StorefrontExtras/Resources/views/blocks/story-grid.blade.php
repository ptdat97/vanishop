@if ($stories !== [])
    <section @class(['mb-16 md:mb-24', 'vani-panel' => $tone !== 'plain']) data-tone="{{ $tone }}" data-block="extras_story_grid">
        @include('theme::partials.section-heading', ['title' => $title, 'overline' => $overline, 'links' => $links])
        @if ($layout === 'rail')
            <div class="vani-rail vani-rail-wide" data-vani-rail>
                <div class="vani-rail-track" data-rail-track tabindex="0" role="region" aria-label="{{ $title !== '' ? $title : __('vani-storefront-extras::texts.story_grid_block.story_grid') }}">
                    @foreach ($stories as $story)
                        @include('theme::partials.image-tile', ['image' => $story['image'], 'imageMobile' => $story['image_mobile'], 'title' => $story['title'], 'text' => $story['text'], 'link' => $story['link'], 'class' => 'vani-tile-portrait', 'layout' => [null, 3, 1]])
                    @endforeach
                </div>
                @include('theme::partials.rail-controls')
            </div>
        @else
            <div class="vani-mosaic" data-count="{{ count($stories) }}">
                @foreach ($stories as $story)
                    @include('theme::partials.image-tile', ['image' => $story['image'], 'imageMobile' => $story['image_mobile'], 'title' => $story['title'], 'text' => $story['text'], 'link' => $story['link'], 'layout' => $loop->first ? [null, 2, 1] : [null, 4, 2]])
                @endforeach
            </div>
        @endif
    </section>
@endif
