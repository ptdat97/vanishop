{{--
    Ảnh responsive (§3.16-5): $src, $srcset (null = chỉ src), $alt, bố cục $layout = [vùng chứa px|null, số cột desktop, số cột mobile],
    $width/$height (tỉ lệ khung, chống nhảy trang), $class, $loading. `$sizes` do Core dựng từ $layout (ImageComposer).
--}}
@if ($hoverOnly ?? false)
    <picture class="vani-product-card-hover" aria-hidden="true" data-vani-card-hover>
        <source media="(hover: hover) and (pointer: fine)" srcset="{{ ($srcset ?? null) ?: $src }}" @if ($sizes) sizes="{{ $sizes }}" @endif>
        <img src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7"
             alt="" width="{{ $width }}" height="{{ $height }}" loading="lazy" decoding="async" fetchpriority="low" class="{{ $class ?? '' }}">
    </picture>
@else
@if ($mobileSource ?? null)
<picture>
    <source media="(max-width: 767px)" srcset="{{ $mobileSource['srcset'] ?: $mobileSource['url'] }}"
        @if ($mobileSource['srcset']) sizes="{{ $mobileSizes }}" @endif
        @if ($mobileSource['width'] && $mobileSource['height']) width="{{ $mobileSource['width'] }}" height="{{ $mobileSource['height'] }}" @endif>
@endif
<img src="{{ $src }}" alt="{{ $alt ?? '' }}"
     @if ($sizes) srcset="{{ $srcset }}" sizes="{{ $sizes }}" @endif
     @if (($width ?? null) && ($height ?? null))
         width="{{ $width }}" height="{{ $height }}"
     @elseif ($width ?? null)
         width="{{ $width }}"
     @elseif ($height ?? null)
         height="{{ $height }}"
     @endif
     loading="{{ $loading ?? 'lazy' }}" decoding="async" @if (($loading ?? 'lazy') === 'eager') fetchpriority="high" @endif class="{{ $class ?? '' }}">
@if ($mobileSource ?? null)</picture>@endif
@endif
