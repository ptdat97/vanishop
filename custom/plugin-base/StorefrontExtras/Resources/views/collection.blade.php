{{-- Một bộ sưu tập trong partial `image-tiles` của theme. --}}
@include('theme::partials.image-tile', [
    'image' => $item['image'], 'imageMobile' => $item['image_mobile'], 'title' => $item['name'], 'text' => '',
    'link' => vani_route('storefront.collection', $item['slug']), 'titleClass' => $small ? 'vani-tile-title' : 'extras-tile-title',
])
