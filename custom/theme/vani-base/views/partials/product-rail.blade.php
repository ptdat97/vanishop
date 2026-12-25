{{-- Dải sản phẩm trượt ngang: $products (thẻ), $label (tên dải cho trình đọc màn hình). Cuộn bằng trình duyệt, không cần thư viện. --}}
<div class="vani-rail" data-vani-rail>
    <div class="vani-rail-track" data-rail-track tabindex="0" role="region" aria-label="{{ $label }}">
        @foreach ($products as $product)
            <div>@include('theme::partials.product-card', ['product' => $product, 'layout' => [null, 4, 2], 'style' => 'grid'])</div>
        @endforeach
    </div>
    @include('theme::partials.rail-controls')
</div>
