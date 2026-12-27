{{-- Nhóm sản phẩm theo bố cục (`BlockLayout`): $products, $layout = rail (dải trượt ngang) | grid (lưới đều) | mosaic (thẻ đầu lớn),
     $label (tên dải cho trình đọc màn hình). --}}
@if ($layout === 'rail')
    @include('theme::partials.product-rail', ['products' => $products, 'label' => $label])
@else
    @include('theme::partials.product-grid', ['products' => $products, 'layout' => null, 'featured' => $layout === 'mosaic'])
@endif
