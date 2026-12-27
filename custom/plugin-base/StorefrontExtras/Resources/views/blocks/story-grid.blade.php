@if ($stories !== [])
    <section @class(['mb-16 md:mb-24', 'vani-panel' => $tone !== 'plain']) data-tone="{{ $tone }}" data-block="extras_story_grid">
        @include('theme::partials.section-heading', ['title' => $title, 'overline' => $overline, 'links' => $links])
        @include('theme::partials.image-tiles', ['items' => $stories, 'itemView' => 'vani-storefront-extras::story', 'label' => $title !== '' ? $title : __('vani-storefront-extras::texts.story_grid_block.story_grid')])
    </section>
@endif
