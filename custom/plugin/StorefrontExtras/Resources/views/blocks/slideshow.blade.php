@if ($slides !== [])
    @includeWhen($layout === 'cover', 'vani-storefront-extras::styles')
    <section @class(['relative mb-16 overflow-hidden md:mb-24', 'extras-bleed' => $layout === 'cover', 'rounded-[var(--radius-theme)]' => $layout !== 'cover', 'vani-carousel swiper' => $multiple])
             data-block="extras_slideshow" data-layout="{{ $layout }}" data-extras-slideshow data-interval="{{ $interval }}"
             @if ($multiple) data-carousel="{{ json_encode(['rewind' => true, 'autoplay' => $interval > 0 ? ['delay' => $interval * 1000] : false]) }}" @endif
             aria-roledescription="carousel" aria-label="{{ __('vani-storefront-extras::texts.slideshow_block.image_slideshow') }}">
        <div @class(['swiper-wrapper' => $multiple]) @if ($layout !== 'cover') data-extras-slides @endif>
            @foreach ($slides as $slide)
                <figure @class(['relative w-full', 'swiper-slide' => $multiple, 'extras-cover-slide' => $layout === 'cover']) aria-roledescription="slide" aria-label="{{ $loop->iteration }} / {{ count($slides) }}">
                    {{-- Slide đầu là ảnh lớn nhất trên trang (LCP): tải ngay, ưu tiên cao; slide sau tải lười. --}}
                    @include('theme::partials.image', [
                        'src' => $slide['image'], 'srcset' => $slide['srcset'], 'alt' => $slide['title'],
                        'mobileSource' => $slide['responsive_image']['mobile'] ?? null,
                        'width' => $slide['responsive_image']['desktop']['width'] ?? null,
                        'height' => $slide['responsive_image']['desktop']['height'] ?? null,
                        'layout' => [$layout === 'cover' ? null : 1152, 1, 1], 'loading' => $loop->first ? 'eager' : 'lazy',
                        'class' => $layout === 'cover' ? '' : 'aspect-4/5 h-auto w-full object-cover md:aspect-video',
                    ])
                    @if ($layout === 'cover' && ($slide['title'] !== '' || $slide['text'] !== ''))
                        <figcaption>
                            @if ($slide['title'] !== '')<h2 class="vani-slide-title">{{ $slide['title'] }}</h2>@endif
                            @if ($slide['text'] !== '')<p>{{ $slide['text'] }}</p>@endif
                            @if ($slide['link'] !== '' && $slide['label'] !== '')<a href="{{ $slide['link'] }}" class="extras-chip">{{ $slide['label'] }}</a>@endif
                        </figcaption>
                    @elseif ($slide['title'] !== '' || $slide['text'] !== '')
                        <figcaption>
                            @if ($slide['title'] !== '')<h2 class="vani-slide-title">{{ $slide['title'] }}</h2>@endif
                            @if ($slide['text'] !== '')<p class="mt-3 max-w-prose text-sm text-muted">{{ $slide['text'] }}</p>@endif
                            @if ($slide['link'] !== '' && $slide['label'] !== '')<a href="{{ $slide['link'] }}" class="vani-text-link mt-4 text-xs tracking-heading uppercase text-primary">{{ $slide['label'] }}</a>@endif
                        </figcaption>
                    @elseif ($slide['link'] !== '')
                        <a href="{{ $slide['link'] }}" class="absolute inset-0"><span class="sr-only">{{ __('vani-storefront-extras::storefront.view') }}</span></a>
                    @endif
                </figure>
            @endforeach
        </div>
        @if ($multiple)
            <button type="button" class="vani-carousel-nav left-2" data-carousel-prev aria-label="{{ __('theme::common.previous_image') }}">‹</button>
            <button type="button" class="vani-carousel-nav right-2" data-carousel-next aria-label="{{ __('theme::common.next_image') }}">›</button>
        @endif
    </section>
@endif
