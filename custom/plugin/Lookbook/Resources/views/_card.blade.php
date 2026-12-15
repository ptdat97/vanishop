<a href="{{ $lookbook['url'] }}" class="group block" data-lookbook-card>
    <div class="aspect-[4/5] overflow-hidden rounded-[var(--radius-theme)] bg-subtle">
        @if ($lookbook['cover_url'])
            <img src="{{ $lookbook['cover_url'] }}" alt="" loading="lazy" class="h-full w-full object-cover transition-transform duration-700 ease-[var(--ease-runway)] group-hover:scale-[1.024]">
        @endif
    </div>
    <p class="mt-3 font-normal text-foreground underline-offset-4 group-hover:underline group-hover:decoration-gold">{{ $lookbook['name'] }}</p>
    <p class="mt-0.5 text-xs tabular-nums text-muted">{{ trans_choice('vani-lookbook::storefront.photo_count', $lookbook['images_count'], ['count' => $lookbook['images_count']]) }}</p>
</a>
