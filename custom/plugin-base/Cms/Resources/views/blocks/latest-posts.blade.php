@if ($posts !== [])
    <section class="mb-16 md:mb-24" data-block="cms_latest_posts">
        @include('theme::partials.section-heading', [
            'title' => $title !== '' ? $title : __('vani-cms::storefront.latest_posts'),
            'links' => [['label' => __('vani-cms::storefront.view_all'), 'url' => vani_route('storefront.p.vani-cms.blog')]],
        ])
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($posts as $post)
                @include('vani-cms::_post-card', ['post' => $post])
            @endforeach
        </div>
    </section>
@endif
