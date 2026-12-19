{{-- Banner đầu trang danh mục / thương hiệu / bộ sưu tập, trước bộ lọc. Ảnh mobile thiếu → ảnh desktop. --}}
<section class="relative mb-8 overflow-hidden rounded-[var(--radius-theme)] bg-subtle" data-vani-store-contents-banner>
    @if ($banner['desktop'])
        @include('theme::partials.image', [
            'src' => $banner['desktop'], 'srcset' => $banner['desktop_srcset'],
            'mobileSource' => $banner['responsive_image']['mobile'] ?? null,
            'width' => $banner['responsive_image']['desktop']['width'] ?? null,
            'height' => $banner['responsive_image']['desktop']['height'] ?? null,
            'alt' => $banner['title'] ?? '', 'loading' => 'eager',
            'imageSizes' => '(min-width: 96rem) 86rem, (min-width: 80rem) 71rem, 100vw',
            'class' => 'aspect-4/5 h-auto w-full object-cover md:aspect-video',
        ])
    @endif
    @if ($banner['title'] || $banner['html'] || $banner['button_url'])
        <div @class(['p-6 md:p-10', 'absolute inset-0 flex flex-col justify-center bg-primary/35 text-surface' => $banner['desktop']])>
            @if ($banner['title'])<h2 class="vani-editorial-title">{{ $banner['title'] }}</h2>@endif
            @if ($banner['html'])<div @class(['vani-prose mt-3 max-w-xl', 'vani-prose-inverse' => $banner['desktop']])>{!! $banner['html'] !!}</div>@endif
            @if ($banner['button_url'])
                <a href="{{ $banner['button_url'] }}" class="vani-button-primary mt-5 w-fit">{{ $banner['button_text'] }}</a>
            @endif
        </div>
    @endif
</section>
