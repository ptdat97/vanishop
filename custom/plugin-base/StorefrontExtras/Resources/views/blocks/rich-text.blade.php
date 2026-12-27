<section class="mb-10 max-w-3xl" data-block="rich_text">
    @if ($title !== '')<h2 class="vani-section-title mb-4">{{ $title }}</h2>@endif
    <div class="vani-prose text-foreground">{!! $bodyHtml !!}</div>
</section>
