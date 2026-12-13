{{-- Banner đầu trang có h1 (trang tất cả danh mục; danh mục / thương hiệu / bộ sưu tập) — dữ liệu từ CatalogBannerView.
     $markers: thuộc tính data-* đánh dấu banner (vd. listing-banner, category-banner). --}}
<section class="vani-catalog-banner mb-8 overflow-hidden rounded-[var(--radius-theme)] bg-subtle md:mb-12" aria-labelledby="{{ $titleId }}" @foreach ($markers as $marker) data-{{ $marker }} @endforeach>
    @if ($bannerImage)
        <div class="vani-catalog-banner-media aspect-4/5 overflow-hidden md:aspect-video">
            @include('theme::partials.image', [
                'src' => $bannerImage, 'srcset' => $bannerImageSrcset, 'mobileSource' => $responsiveImage['mobile'] ?? null,
                'imageSizes' => '(min-width: 1440px) 700px, (min-width: 768px) 60vw, 100vw',
                'width' => $responsiveImage['desktop']['width'] ?? 1600, 'height' => $responsiveImage['desktop']['height'] ?? 900,
                'loading' => 'eager', 'class' => 'h-full w-full object-cover',
            ])
        </div>
    @endif
    <div class="vani-catalog-banner-copy flex flex-col items-start justify-center">
        @if ($logoUrl)
            <img src="{{ $logoUrl }}" @if ($logoSrcset) srcset="{{ $logoSrcset }}" sizes="128px" @endif alt="{{ $logoAlt ?? '' }}" width="128" height="56" class="mb-4 h-14 w-32 max-w-full object-contain object-left">
        @endif
        @if ($eyebrow)
            <p class="mb-3 text-xs font-medium uppercase tracking-[0.14em] text-accent">{{ $eyebrow }}</p>
        @endif
        <h1 id="{{ $titleId }}" class="vani-editorial-title">{{ $heading }}</h1>
        @if ($introHtml)
            <div class="vani-prose mt-3 max-w-prose text-sm leading-relaxed text-accent sm:text-base">{!! $introHtml !!}</div>
        @elseif ($intro)
            <p class="mt-3 max-w-prose text-sm leading-relaxed text-accent sm:text-base">{{ $intro }}</p>
        @endif
        <a href="{{ $actionUrl }}" class="vani-text-link mt-3">{{ $actionLabel }}</a>
    </div>
</section>
