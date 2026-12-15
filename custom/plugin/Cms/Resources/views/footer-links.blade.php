<nav aria-label="{{ __('vani-cms::storefront.information') }}" class="text-sm">
    <h2 class="vani-panel-title text-primary">{{ __('vani-cms::storefront.information') }}</h2>
    <ul>
        @foreach ($links as $link)
            <li><a href="{{ $link['url'] }}"><span class="vani-hover-underline">{{ $link['label'] }}</span></a></li>
        @endforeach
    </ul>
</nav>
