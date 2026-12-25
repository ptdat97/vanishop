{{-- Ảnh phủ kín ô `.extras-media`: $image / $mobile = {url, srcset, width, height}|null, $layout như partial ảnh của theme. --}}
@if ($image !== null)
    @include('theme::partials.image', [
        'src' => $image['url'], 'srcset' => $image['srcset'], 'mobileSource' => $mobile ?? null, 'alt' => '',
        'width' => $image['width'], 'height' => $image['height'], 'layout' => $layout,
    ])
@endif
