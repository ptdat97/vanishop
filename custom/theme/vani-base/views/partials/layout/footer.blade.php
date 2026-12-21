{{-- Storefront footer --}}
<footer class="vani-site-footer mt-16 border-t border-border bg-background md:mt-12">

    {{-- Main footer --}}
    <div class="container py-10 md:py-12 lg:py-16">
        <div class="grid grid-cols-2 items-start gap-x-6 gap-y-8 text-sm leading-6 text-muted md:gap-x-8 lg:grid-cols-4">

            {{-- Footer navigation --}}
            @forelse ($shell['menus']['footer'] as $location => $items)
                <nav
                    class="vani-footer-column min-w-0"
                    @if (($title = $shell['menus']['footer_titles'][$location] ?? null) !== null)
                        aria-labelledby="{{ $location }}-heading"
                    @else
                        aria-label="{{ $location }}"
                    @endif
                    data-menu="{{ $location }}"
                >
                    @if ($title !== null)
                        <h2 id="{{ $location }}-heading" class="vani-footer-heading">{{ $title }}</h2>
                    @endif
                    @include('theme::partials.menu-list', [
                        'items' => $items,
                    ])
                </nav>
            @empty
                <nav
                    class="vani-footer-column min-w-0"
                    aria-labelledby="footer-help-heading"
                >
                    <h2
                        id="footer-help-heading"
                        class="vani-footer-heading"
                    >
                        {{ __('theme::layout.help') }}
                    </h2>

                    <a
                        href="{{ vani_route('storefront.track') }}"
                        class="transition-colors hover:text-primary"
                    >
                        {{ __('theme::common.track_order') }}
                    </a>
                </nav>
            @endforelse

            {{-- Plugin columns --}}
            <x-vani::hook-slot name="vani.storefront.footer.columns" />

            {{-- Contact information --}}
            @if ($contact = $shell['contact'])
                <div class="vani-footer-column col-span-2 min-w-0 lg:col-span-1">

                    <h2 class="vani-footer-heading">
                        {{ __('theme::layout.contact') }}
                    </h2>

                    <address
                        class="flex flex-col items-start gap-2 not-italic wrap-anywhere"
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

                </div>
            @endif

        </div>
    </div>

    {{-- Footer bottom --}}
    <div class="border-t border-border">
        <div class="container flex flex-col gap-3 py-5 text-xs leading-5 text-muted md:flex-row md:items-center md:justify-between">

            <p>{{ $shell['copyright'] }}</p>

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
