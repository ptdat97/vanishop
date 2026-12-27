<section class="mb-16 max-w-3xl md:mb-24" data-block="rich_text">
    @include('theme::partials.section-heading', ['title' => $title])
    <div class="vani-prose text-foreground">{!! $bodyHtml !!}</div>
</section>
