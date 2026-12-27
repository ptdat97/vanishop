{{-- Một ô của "Lưới câu chuyện" (partial `image-tiles` của theme). --}}
@include('theme::partials.image-tile', ['image' => $item['image'], 'imageMobile' => $item['image_mobile'], 'title' => $item['title'], 'text' => $item['text'], 'link' => $item['link']])
