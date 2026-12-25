{{-- Điểm trung bình + số đánh giá: dưới thẻ sản phẩm (chữ) và dưới tên ở trang sản phẩm (link tới khối đánh giá). --}}
@if ($href)
    <a href="{{ $href }}" class="mt-2 inline-flex min-h-11 items-center gap-2 text-sm text-muted" data-vani-rating>
        @include('vani-product-reviews::stars', ['value' => $rating['average']])
        <span aria-hidden="true">{{ $average }} ({{ vani_number($rating['count']) }})</span>
        <span class="sr-only">{{ trans_choice('vani-product-reviews::storefront.summary', $rating['count'], ['average' => $average]) }}</span>
    </a>
@else
    <p class="flex items-center gap-1.5 text-xs text-muted" data-vani-rating>
        @include('vani-product-reviews::stars', ['value' => $rating['average']])
        <span aria-hidden="true">{{ $average }} ({{ vani_number($rating['count']) }})</span>
        <span class="sr-only">{{ trans_choice('vani-product-reviews::storefront.summary', $rating['count'], ['average' => $average]) }}</span>
    </p>
@endif
