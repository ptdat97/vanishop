{{-- $collection gồm slug, name, description (văn bản thuần, có thể null), image_url, image_srcset (CollectionPages::listed). --}}
<a href="{{ vani_route('storefront.collection', $collection['slug']) }}" class="group block min-w-0 pb-3" data-collection-card>
    <div class="mb-3 aspect-[3/2] overflow-hidden rounded-[var(--radius-theme)] bg-subtle">
        @if ($collection['image_url'])
            @include('theme::partials.image', ['src' => $collection['image_url'], 'srcset' => $collection['image_srcset'] ?: null, 'alt' => '', 'layout' => [null, 3, 1], 'width' => 600, 'height' => 400, 'class' => 'h-full w-full object-cover', 'loading' => 'lazy'])
        @else
            <div class="grid h-full place-items-center text-muted" aria-hidden="true">
                <svg viewBox="0 0 48 48" class="size-9" fill="none"><rect x="7" y="10" width="34" height="28" rx="3.5" stroke="currentColor" stroke-width="1.5"/><path d="m7 31 9.5-9.5a2 2 0 0 1 2.8 0L29 31m-3-3 4.5-4.5a2 2 0 0 1 2.8 0L41 31" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
            </div>
        @endif
    </div>
    <div class="flex min-h-11 items-start justify-between gap-2 text-sm font-normal">
        <div class="min-w-0 break-words">
            <h3><span class="vani-hover-underline">{{ $collection['name'] }}</span></h3>
            @if ($collection['description'] ?? null)
                <p class="mt-1 line-clamp-2 text-muted">{{ $collection['description'] }}</p>
            @endif
        </div>
        <x-theme::chevron-icon direction="right" class="size-4 shrink-0 text-muted mt-0.5" />
    </div>
</a>
