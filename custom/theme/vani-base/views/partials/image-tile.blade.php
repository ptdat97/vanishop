{{-- Ô ảnh có chữ phủ (`.vani-tile`), dùng trong partial `image-tiles`: $image / $imageMobile = {url, srcset, width, height}|null,
     $layout như partial ảnh, $title, $text, $link (rỗng = không link), $class, $titleClass. --}}
<div class="vani-tile {{ $class ?? '' }}">
    @if ($image !== null)
        @include('theme::partials.image', [
            'src' => $image['url'], 'srcset' => $image['srcset'], 'mobileSource' => $imageMobile ?? null, 'alt' => '',
            'width' => $image['width'], 'height' => $image['height'], 'class' => '',
        ])
    @endif
    @if ($title !== '' || $text !== '')
        <div class="vani-tile-caption">
            @if ($title !== '')
                <h3 class="{{ $titleClass ?? 'vani-tile-title' }}">@if ($link !== '')<a class="vani-tile-link" href="{{ $link }}">{{ $title }}</a>@else{{ $title }}@endif</h3>
            @endif
            @if ($text !== '')
                <p class="vani-tile-text">{{ $text }}</p>
            @endif
        </div>
    @endif
    @if ($title === '' && $link !== '')
        <a class="vani-tile-link" href="{{ $link }}"><span class="sr-only">{{ __('theme::common.view') }}</span></a>
    @endif
</div>
