@if ($slides !== [])
    <section @class(['relative mb-10 overflow-hidden rounded-[var(--radius-theme)]', 'vani-carousel swiper' => $multiple])
             data-block="extras_slideshow" data-extras-slideshow data-interval="{{ $interval }}"
             @if ($multiple) data-carousel="{{ json_encode(['rewind' => true, 'autoplay' => $interval > 0 ? ['delay' => $interval * 1000] : false]) }}" @endif
             aria-roledescription="carousel" aria-label="{{ __('vani-storefront-extras::texts.slideshow_block.image_slideshow') }}">
        <div @class(['swiper-wrapper' => $multiple]) data-extras-slides>
            @foreach ($slides as $slide)
                <figure @class(['relative w-full', 'swiper-slide' => $multiple]) aria-roledescription="slide" aria-label="{{ $loop->iteration }} / {{ count($slides) }}">
                    {{-- Slide đầu là ảnh lớn nhất trên trang (LCP): tải ngay, ưu tiên cao; slide sau tải lười. --}}
                    @include('theme::partials.image', [
                        'src' => $slide['image'], 'srcset' => $slide['srcset'], 'alt' => $slide['title'],
                        'mobileSource' => $slide['responsive_image']['mobile'] ?? null,
                        'width' => $slide['responsive_image']['desktop']['width'] ?? null,
                        'height' => $slide['responsive_image']['desktop']['height'] ?? null,
                        'layout' => [1152, 1, 1], 'loading' => $loop->first ? 'eager' : 'lazy',
                        'class' => 'aspect-4/5 h-auto w-full object-cover md:aspect-video',
                    ])
                    @if ($slide['title'] !== '' || $slide['text'] !== '')
                        <figcaption class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-primary/65 to-transparent p-6 text-surface">
                            @if ($slide['title'] !== '')<h2 class="vani-slide-title">{{ $slide['title'] }}</h2>@endif
                            @if ($slide['text'] !== '')<p class="mt-2 text-sm">{{ $slide['text'] }}</p>@endif
                            @if ($slide['link'] !== '' && $slide['label'] !== '')<a href="{{ $slide['link'] }}" class="mt-4 inline-flex min-h-11 items-center rounded-[var(--radius-theme)] bg-surface px-5 py-2.5 text-xs font-medium tracking-[0.14em] uppercase text-primary">{{ $slide['label'] }}</a>@endif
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
