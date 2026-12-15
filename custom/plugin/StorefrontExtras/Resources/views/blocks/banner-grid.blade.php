@if ($cells !== [])
    <section @class(['mb-10 grid gap-4', 'md:grid-cols-2' => $layout === 2 || $layout === 4, 'md:grid-cols-3 md:grid-rows-2' => $layout === 3]) data-block="extras_banner_grid">
        @foreach ($cells as $cell)
            <a href="{{ $cell['href'] }}" @class(['group relative block aspect-4/5 overflow-hidden rounded-[var(--radius-theme)] md:aspect-video', 'md:col-span-2 md:row-span-2' => $layout === 3 && $cell['wide']])>
                {{-- Partial ảnh của theme tính `sizes` từ `image_layout` (BannerGridBlock dựng sẵn). --}}
                @include('theme::partials.image', ['src' => $cell['image'], 'srcset' => $cell['srcset'], 'mobileSource' => $cell['responsive_image']['mobile'] ?? null, 'width' => $cell['responsive_image']['desktop']['width'] ?? null, 'height' => $cell['responsive_image']['desktop']['height'] ?? null, 'alt' => $cell['title'], 'layout' => $cell['image_layout'], 'class' => 'absolute inset-0 h-full w-full object-cover transition-transform duration-700 ease-[var(--ease-runway)] group-hover:scale-[1.024]'])
                @if ($cell['title'] !== '')<span class="absolute bottom-3 left-3 rounded-[var(--radius-theme)] border border-border bg-surface/95 px-3 py-1.5 text-[11px] font-medium tracking-[0.14em] uppercase text-primary">{{ $cell['title'] }}</span>@endif
            </a>
        @endforeach
    </section>
@endif
