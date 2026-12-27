@if ($categories !== [])
    <section class="mb-16 md:mb-24" data-block="extras_category_grid">
        @include('theme::partials.section-heading', ['title' => $title])
        <div class="grid grid-cols-2 gap-4 md:grid-cols-3">
            @foreach ($categories as $category)
                @include('theme::partials.category-card', ['category' => $category])
            @endforeach
        </div>
    </section>
@endif
