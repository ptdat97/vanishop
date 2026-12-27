<section class="mb-16 overflow-hidden bg-subtle md:mb-24" data-block="hero" data-vani-motion="rise">
    <div @class(['grid items-center', 'md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]' => $imageUrl !== ''])>
        <div class="min-w-0 p-[clamp(1.75rem,4vw,5rem)]">
            <h2 class="vani-editorial-title text-primary">{{ $title }}</h2>
            @if ($subtitle !== '')<p class="mt-3 max-w-prose break-words text-sm leading-relaxed text-accent sm:text-base">{{ $subtitle }}</p>@endif
            @if ($linkUrl !== '' && $linkLabel !== '')
                <a href="{{ $linkUrl }}" class="vani-button-primary mt-6">{{ $linkLabel }}</a>
            @endif
        </div>
        @if ($imageUrl !== '')
            {{-- Banner đầu trang thường là ảnh lớn nhất (LCP): tải ngay, ưu tiên cao; srcset khi ảnh từ Thư viện ảnh. --}}
            <div class="row-start-1 aspect-4/5 overflow-hidden md:col-start-2 md:aspect-[5/4]">
                @include('theme::partials.image', [
                    'src' => isset($responsive_image['mobile']) ? $responsive_image['desktop']['url'] : $imageUrl,
                    'srcset' => isset($responsive_image['mobile']) ? $responsive_image['desktop']['srcset'] : $imageSrcset,
                    'mobileSource' => $responsive_image['mobile'] ?? null,
                    'imageSizes' => '(min-width: 1440px) 760px, (min-width: 768px) 60vw, 100vw',
                    'width' => 800, 'height' => 600, 'loading' => 'eager', 'class' => 'h-full w-full object-cover',
                ])
            </div>
        @endif
    </div>
</section>
