@if ($brands !== [])
    <section class="mb-16 md:mb-24" data-block="brand_grid">
        @include('theme::partials.section-heading', ['title' => $title])
        @include('theme::partials.brand-grid', ['brands' => $brands])
    </section>
@endif
