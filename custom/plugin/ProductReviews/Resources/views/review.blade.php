{{-- Một đánh giá công khai. $review null = mẫu trống trong <template>, product-reviews.js điền khi lọc hoặc xem thêm. --}}
<li class="border-t border-border py-4 text-sm" data-review>
    <div class="flex flex-wrap items-center gap-2">
        @include('vani-product-reviews::stars', ['value' => $review['rating'] ?? 0])
        <span class="sr-only" data-review-rating>{{ $review ? __('vani-product-reviews::storefront.stars', ['count' => $review['rating']]) : '' }}</span>
        <strong class="font-medium" data-review-author>{{ $review['author'] ?? '' }}</strong>
        <span class="text-xs text-muted" data-review-date>{{ $review ? vani_date($review['published_at']) : '' }}</span>
    </div>
    <p class="mt-1 text-xs text-muted" data-review-variant @if (empty($review['variant_label'])) hidden @endif>{{ empty($review['variant_label']) ? '' : __('vani-product-reviews::storefront.bought', ['variant' => $review['variant_label']]) }}</p>
    <p class="mt-2 font-medium" data-review-title @if (empty($review['title'])) hidden @endif>{{ $review['title'] ?? '' }}</p>
    <p class="mt-1 whitespace-pre-line" data-review-body>{{ $review['body'] ?? '' }}</p>
    <div class="mt-3 flex flex-wrap gap-2" data-review-photos @if (empty($review['photos'])) hidden @endif>
        @foreach ($review['photos'] ?? [] as $photo)
            <a href="{{ $photo['url'] }}" target="_blank" rel="noopener"><img src="{{ $photo['thumb_url'] }}" alt="{{ __('vani-product-reviews::storefront.photo_alt') }}" width="64" height="64" loading="lazy" class="size-16 object-cover"></a>
        @endforeach
    </div>
    <div class="mt-3 bg-subtle p-3" data-review-reply @if (empty($review['reply'])) hidden @endif>
        <p class="text-xs font-medium">{{ __('vani-product-reviews::storefront.store_reply') }}</p>
        <p class="mt-1 whitespace-pre-line" data-review-reply-body>{{ $review['reply']['body'] ?? '' }}</p>
    </div>
</li>
