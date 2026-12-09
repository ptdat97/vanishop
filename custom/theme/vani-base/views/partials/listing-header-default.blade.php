{{-- Phần đầu trang danh mục / thương hiệu / bộ sưu tập mặc định (khi không có banner từ plugin StoreContents). --}}
<section class="vani-catalog-banner mb-8 overflow-hidden rounded-[var(--radius-theme)] bg-subtle md:mb-12" aria-labelledby="listing-title" data-listing-banner data-{{ $type }}-banner>
    <div class="vani-catalog-banner-copy flex flex-col items-start justify-center">
        <h1 id="listing-title" class="vani-editorial-title">{{ $page['name'] }}</h1>
        @if (! empty($page['description_html']))
            <div class="vani-prose mt-3 max-w-prose text-sm leading-relaxed text-accent sm:text-base">{!! $page['description_html'] !!}</div>
        @elseif ($page['description'])
            <p class="mt-3 max-w-prose text-sm leading-relaxed text-accent sm:text-base">{{ $page['description'] }}</p>
        @endif
        @if ($imageUrl = $page['image_url'] ?? $page['logo_url'] ?? null)
            <div class="vani-catalog-banner-media overflow-hidden">
                <img src="{{ $imageUrl }}" alt="" class="h-full w-full object-cover" width="1600" height="900" fetchpriority="high" decoding="async"
                    @if ($page['image_srcset'] ?? $page['logo_srcset']) srcset="{{ $page['image_srcset'] ?? $page['logo_srcset'] }}" sizes="(min-width: 1440px) 700px, (min-width: 768px) 60vw, 100vw" @endif>
            </div>
        @endif
        <a href="#listing-products" class="vani-text-link mt-3">{{ __('theme::catalog.browse_products') }}</a>
    </div>
</section>
