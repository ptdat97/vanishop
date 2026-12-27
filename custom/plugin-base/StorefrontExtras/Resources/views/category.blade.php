{{-- Một danh mục trong partial `image-tiles` của theme; ô nhỏ của lưới ghép không đủ chỗ cho danh mục con. --}}
<div class="vani-tile {{ $class }}">
    @if ($item['image'] !== null)
        @include('theme::partials.image', [
            'src' => $item['image']['url'], 'srcset' => $item['image']['srcset'], 'mobileSource' => $item['image_mobile'], 'alt' => '',
            'width' => $item['image']['width'], 'height' => $item['image']['height'], 'class' => '',
        ])
    @endif
    <div class="vani-tile-caption">
        <h3 class="{{ $small ? 'vani-tile-title' : 'extras-tile-title' }}"><a class="vani-tile-link" href="{{ vani_route('storefront.category', $item['slug']) }}">{{ $item['name'] }}</a></h3>
        @if (! $small && $item['children'] !== [])
            <ul class="extras-chips">
                @foreach ($item['children'] as $child)
                    <li><a class="extras-chip" href="{{ vani_route('storefront.category', $child['slug']) }}">{{ $child['name'] }}</a></li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
