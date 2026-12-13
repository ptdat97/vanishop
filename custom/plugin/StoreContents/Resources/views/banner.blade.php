{{-- Banner đầu trang danh mục / thương hiệu / bộ sưu tập, trước bộ lọc. Ảnh mobile thiếu → ảnh desktop. --}}
<section class="relative mb-6 overflow-hidden rounded-[var(--radius-theme)] bg-slate-100" data-vani-store-contents-banner>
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
        <div @class(['p-6', 'absolute inset-0 flex flex-col justify-center bg-black/30 text-white' => $banner['desktop']])>
            @if ($banner['title'])<h2 class="text-2xl font-semibold">{{ $banner['title'] }}</h2>@endif
            @if ($banner['html'])<div class="vani-prose mt-2 max-w-xl">{!! $banner['html'] !!}</div>@endif
            @if ($banner['button_url'])
                <a href="{{ $banner['button_url'] }}" class="mt-4 inline-block w-fit rounded-[var(--radius-theme)] bg-primary px-4 py-2 text-sm font-medium text-white">{{ $banner['button_text'] }}</a>
            @endif
        </div>
    @endif
</section>
