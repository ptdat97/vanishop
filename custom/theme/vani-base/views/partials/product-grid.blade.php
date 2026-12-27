{{-- $style = grid|list; $gridClass và $layout tùy chỉnh theo vùng hiển thị; $featured = thẻ đầu lớn gấp đôi (`.vani-product-mosaic`); $eager = số ảnh đầu tải ngay (lưới là nội dung chính, hàng đầu nằm trong màn hình đầu). --}}
@php($productStyle = $style ?? 'grid')
@php($imageLayout = $layout ?? ($productStyle === 'list' ? [null, 10, 5] : [null, 4, 2]))
<div class="{{ $gridClass ?? (($featured ?? false) ? 'vani-product-mosaic' : ($productStyle === 'list' ? 'space-y-4' : 'grid grid-cols-2 gap-x-4 gap-y-9 md:grid-cols-4 md:gap-x-5 md:gap-y-14 xl:gap-x-8')) }}" @if ($stagger ?? false) data-vani-motion-stagger @endif>
    @foreach ($products as $product)
        @include('theme::partials.product-card', ['product' => $product, 'layout' => ($featured ?? false) && $loop->first ? [null, 2, 1] : $imageLayout, 'style' => $productStyle, 'loading' => $loop->index < ($eager ?? 0) ? 'eager' : 'lazy'])
    @endforeach
</div>
