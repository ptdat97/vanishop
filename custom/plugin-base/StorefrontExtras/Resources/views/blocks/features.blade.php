@if ($items !== [])
    <section class="mb-16 grid gap-6 rounded-[var(--radius-theme)] bg-subtle p-6 sm:grid-cols-2 md:grid-cols-4 md:mb-24 md:p-8" data-block="extras_features">
        @foreach ($items as $item)
            <div class="relative flex gap-3.5">
                <svg aria-hidden="true" viewBox="0 0 24 24" class="h-7 w-7 shrink-0 text-primary" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $item['icon_path'] }}"/></svg>
                <div>
                    <p class="text-xs font-semibold tracking-[0.12em] uppercase text-primary">@if ($item['link'] !== '')<a href="{{ $item['link'] }}" class="after:absolute after:inset-0"><span class="vani-hover-underline">{{ $item['title'] }}</span></a>@else{{ $item['title'] }}@endif</p>
                    @if ($item['text'] !== '')<p class="mt-1 text-sm text-muted">{{ $item['text'] }}</p>@endif
                </div>
            </div>
        @endforeach
    </section>
@endif
