{{-- $category gồm slug, name, image_url và parent_name tùy chọn. --}}
<a href="{{ vani_route('storefront.category', $category['slug']) }}" class="group block min-w-0 pb-3" data-category-card>
    <div class="mb-3 aspect-[4/3] overflow-hidden rounded-[var(--radius-theme)] bg-subtle">
        @if ($category['image_url'])
            <img src="{{ $category['image_url'] }}" alt="" class="h-full w-full object-cover" width="480" height="360" loading="lazy" decoding="async">
        @else
            <div class="grid h-full place-items-center text-muted" aria-hidden="true">
                <svg viewBox="0 0 48 48" class="size-9" fill="none"><path d="M7 13.5A3.5 3.5 0 0 1 10.5 10h9l4 4h14A3.5 3.5 0 0 1 41 17.5v18a3.5 3.5 0 0 1-3.5 3.5h-27A3.5 3.5 0 0 1 7 35.5v-22Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
            </div>
        @endif
    </div>
    <div class="flex min-h-11 items-center justify-between gap-2 text-sm font-normal">
        <div class="min-w-0 break-words">
            @if ($category['parent_name'] ?? null)
                <p class="vani-overline mb-1 text-muted">{{ $category['parent_name'] }}</p>
            @endif
            <h3><span class="vani-hover-underline">{{ $category['name'] }}</span></h3>
        </div>
        <x-theme::chevron-icon direction="right" class="size-4 shrink-0 text-muted" />
    </div>
</a>
