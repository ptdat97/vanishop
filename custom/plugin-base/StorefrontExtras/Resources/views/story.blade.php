{{-- Một ô của "Lưới câu chuyện": $story, $class, $imageLayout. --}}
<div class="extras-media {{ $class }}">
    @include('vani-storefront-extras::media', ['image' => $story['image'], 'mobile' => $story['image_mobile'], 'layout' => $imageLayout])
    @if ($story['title'] !== '' || $story['text'] !== '')
        <div class="extras-caption">
            @if ($story['title'] !== '')
                <h3 class="extras-story-title">@if ($story['link'] !== '')<a class="extras-cover-link" href="{{ $story['link'] }}">{{ $story['title'] }}</a>@else{{ $story['title'] }}@endif</h3>
            @endif
            @if ($story['text'] !== '')
                <p class="extras-story-text">{{ $story['text'] }}</p>
            @endif
        </div>
    @endif
    @if ($story['title'] === '' && $story['link'] !== '')
        <a class="extras-cover-link" href="{{ $story['link'] }}"><span class="sr-only">{{ __('vani-storefront-extras::storefront.view') }}</span></a>
    @endif
</div>
