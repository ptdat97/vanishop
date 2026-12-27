{{-- Một ô ảnh có chữ phủ của khối trang chủ: $lookbook (có `responsive_image`), $imageLayout như partial ảnh của theme. --}}
<a href="{{ $lookbook['url'] }}" class="lookbook-tile" data-lookbook-tile>
    @if ($lookbook['responsive_image'])
        @include('theme::partials.image', [
            'src' => $lookbook['responsive_image']['desktop']['url'], 'srcset' => $lookbook['responsive_image']['desktop']['srcset'],
            'mobileSource' => $lookbook['responsive_image']['mobile'] ?? null, 'alt' => '',
            'width' => $lookbook['responsive_image']['desktop']['width'], 'height' => $lookbook['responsive_image']['desktop']['height'],
            'layout' => $imageLayout,
        ])
    @endif
    <span class="lookbook-caption">
        <span class="lookbook-name block">{{ $lookbook['name'] }}</span>
        <span class="lookbook-count block">{{ trans_choice('vani-lookbook::storefront.photo_count', $lookbook['images_count'], ['count' => $lookbook['images_count']]) }}</span>
    </span>
</a>
