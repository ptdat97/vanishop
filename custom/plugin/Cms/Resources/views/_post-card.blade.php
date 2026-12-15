<article class="overflow-hidden rounded-[var(--radius-theme)] border border-border bg-surface">
    @if ($post['cover_url'])
        <a href="{{ $post['url'] }}"><img src="{{ $post['cover_url'] }}" alt=""
                @if (! empty($post['cover_srcset'])) srcset="{{ $post['cover_srcset'] }}" sizes="(min-width: 72rem) 24rem, (min-width: 48rem) 33vw, 100vw" @endif
                @if (! empty($post['cover_width']) && ! empty($post['cover_height'])) width="{{ $post['cover_width'] }}" height="{{ $post['cover_height'] }}" @endif loading="lazy" class="aspect-[16/9] w-full object-cover"></a>
    @endif
    <div class="p-5">
        <h3 class="font-serif text-lg font-normal tracking-[0.01em] text-foreground"><a href="{{ $post['url'] }}" class="underline-offset-4 hover:underline hover:decoration-gold">{{ $post['title'] }}</a></h3>
        @if ($post['published_date'])<p class="vani-overline mt-1.5 text-muted">{{ $post['published_date'] }}</p>@endif
        <p class="mt-2.5 text-sm text-muted">{{ $post['excerpt'] }}</p>
    </div>
</article>
