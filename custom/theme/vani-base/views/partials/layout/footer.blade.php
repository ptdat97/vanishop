{{-- Storefront footer --}}
<footer class="vani-site-footer mt-12 border-t border-border bg-background">

    {{-- Điện thoại: accordion một cột; từ md: các cột (components/footer-section). --}}
    <div class="container md:py-12 lg:py-16">
        <div class="vani-footer-columns text-sm leading-6 text-muted md:grid md:grid-cols-2 md:items-start md:gap-x-8 md:gap-y-8 lg:grid-cols-4">

            {{-- Footer navigation --}}
            @forelse ($shell['menus']['footer'] as $location => $items)
                @if (($title = $shell['menus']['footer_titles'][$location] ?? null) !== null)
                    <x-theme::footer-section as="nav" :title="$title" data-menu="{{ $location }}">
                        @include('theme::partials.menu-list', ['items' => $items])
                    </x-theme::footer-section>
                @else
                    <nav class="vani-footer-column max-md:py-3" aria-label="{{ $location }}" data-menu="{{ $location }}">
                        @include('theme::partials.menu-list', ['items' => $items])
                    </nav>
                @endif
            @empty
                <x-theme::footer-section as="nav" :title="__('theme::layout.help')">
                    <a href="{{ vani_route('storefront.track') }}" class="transition-colors hover:text-primary">{{ __('theme::common.track_order') }}</a>
                </x-theme::footer-section>
            @endforelse

            {{-- Plugin columns --}}
            <x-vani::hook-slot name="vani.storefront.footer.columns" />

            {{-- Contact information --}}
            @if ($contact = $shell['contact'])
                <x-theme::footer-section :title="__('theme::layout.contact')">
                    <address
                        class="flex flex-col items-start not-italic wrap-anywhere"
                        data-vani-footer-contact
                    >
                        @if ($contact['phone'])
                            <a
                                href="{{ $contact['phone_href'] }}"
                                class="transition-colors hover:text-primary"
                            >
                                {{ $contact['phone'] }}
                            </a>
                        @endif

                        @if ($contact['email'])
                            <a
                                href="mailto:{{ $contact['email'] }}"
                                class="transition-colors hover:text-primary"
                            >
                                {{ $contact['email'] }}
                            </a>
                        @endif

                        @if ($contact['address'])
                            <p>
                                {!! nl2br(e($contact['address'])) !!}
                            </p>
                        @endif

                        @if ($contact['socials'] !== [])
                            <ul class="flex flex-wrap items-center gap-x-4 gap-y-2">
                                @foreach ($contact['socials'] as $social)
                                    <li>
                                        <a
                                            href="{{ $social['url'] }}"
                                            rel="noopener"
                                            target="_blank"
                                            class="transition-colors hover:text-primary"
                                        >
                                            {{ $social['network'] }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </address>
                </x-theme::footer-section>
            @endif

        </div>
    </div>

    {{-- Footer bottom --}}
    <div class="border-t border-border">
        <div class="container flex flex-wrap items-center justify-between gap-x-6 gap-y-2 py-4 text-xs leading-5 text-muted md:py-5">

            <p>{{ $shell['copyright'] }}</p>

            @include('theme::partials.layout.preferences')

            @if ($shell['payment_methods'] !== [])
                <ul
                    class="flex flex-wrap items-center gap-x-5 gap-y-2"
                    aria-label="{{ __('theme::layout.payment_methods') }}"
                >
                    @foreach ($shell['payment_methods'] as $payment)
                        <li class="whitespace-nowrap">
                            {{ $payment }}
                        </li>
                    @endforeach
                </ul>
            @endif

        </div>
    </div>

</footer>

{{-- Mobile bottom navigation --}}
@include('theme::partials.bottom-nav', [
    'current' => trim($__env->yieldContent('bottom_nav')),
])
