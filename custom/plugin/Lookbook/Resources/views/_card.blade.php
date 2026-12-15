<a href="{{ $lookbook['url'] }}" class="group block" data-lookbook-card>
    <div class="aspect-[4/5] overflow-hidden rounded-[var(--radius-theme)] bg-subtle">
        @if ($lookbook['cover_url'])
            <img src="{{ $lookbook['cover_url'] }}" alt="" loading="lazy" class="h-full w-full object-cover motion-safe:transition-transform motion-safe:duration-[760ms] motion-safe:ease-runway motion-safe:group-hover:scale-[1.024]">
        @endif
    </div>
    <p class="mt-4 font-serif text-lg font-normal tracking-[0.015em] md:text-xl text-foreground"><span class="vani-hover-underline">{{ $lookbook['name'] }}</span></p>
    <p class="mt-0.5 text-xs tabular-nums text-muted">{{ trans_choice('vani-lookbook::storefront.photo_count', $lookbook['images_count'], ['count' => $lookbook['images_count']]) }}</p>
</a>
