<x-theme::footer-section as="nav" :title="__('vani-cms::storefront.information')">
    <ul>
        @foreach ($links as $link)
            <li><a href="{{ $link['url'] }}"><span class="vani-hover-underline">{{ $link['label'] }}</span></a></li>
        @endforeach
    </ul>
</x-theme::footer-section>
