@if ($url !== null && $products !== [])
    <section @class(['mb-16 grid gap-6 md:mb-24 lg:gap-10', 'md:grid-cols-2 md:items-start' => $image !== null]) data-block="extras_featured_collection">
        @if ($image !== null)
            <div class="aspect-[4/5] overflow-hidden bg-subtle">
                @include('theme::partials.image', [
                    'src' => $image['url'], 'srcset' => $image['srcset'], 'mobileSource' => $responsive_image['mobile'] ?? null, 'alt' => $alt,
                    'layout' => [1152, 2, 1], 'width' => $image['width'], 'height' => $image['height'],
                    'class' => 'h-full w-full object-cover',
                ])
            </div>
        @endif
        <div class="min-w-0">
            <h2 class="vani-section-title text-primary">{{ $title }}</h2>
            @if (! empty($description_html))
                <div class="vani-prose mt-3 max-w-prose text-muted">{!! $description_html !!}</div>
            @elseif ($description !== '')
                <p class="mt-3 max-w-prose text-muted">{{ $description }}</p>
            @endif
            <a href="{{ $url }}" class="vani-text-link mt-3">{{ __('vani-storefront-extras::storefront.view_collection') }}</a>
            <div class="mt-4">
                @include('theme::partials.product-grid', [
                    'products' => $products, 'gridClass' => 'grid grid-cols-2 gap-x-2.5 gap-y-6 md:gap-x-6',
                    'layout' => $image === null ? [1152, 2, 2] : [576, 2, 2],
                ])
            </div>
        </div>
    </section>
@endif
