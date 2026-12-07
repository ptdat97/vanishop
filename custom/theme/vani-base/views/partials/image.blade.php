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
<img src="{{ $src }}" alt="{{ $alt ?? '' }}"
     @if ($sizes) srcset="{{ $srcset }}" sizes="{{ $sizes }}" @endif
     @if ($width ?? null) width="{{ $width }}" @endif @if ($height ?? null) height="{{ $height }}" @endif
     loading="{{ $loading ?? 'lazy' }}" decoding="async" @if (($loading ?? 'lazy') === 'eager') fetchpriority="high" @endif class="{{ $class ?? '' }}">
@endif
