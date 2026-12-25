{{-- Storefront footer: hàng liên hệ, các cột menu, dòng cuối. Màu nền tối đặt bằng token ở css/app.css (.vani-site-footer). --}}
<a href="#" class="mt-16 flex min-h-12 items-center justify-center gap-2 bg-subtle text-sm" data-vani-to-top>{{ __('theme::layout.back_to_top') }}<x-theme::icon name="arrow-up" class="size-4 shrink-0" /></a>
<footer class="vani-site-footer bg-background text-muted">

    @if ($contact = $shell['contact'])
        <div class="container flex flex-col gap-6 py-8 md:flex-row md:items-center md:justify-between md:py-12">
            <h2 class="vani-section-title text-primary">{{ __('theme::layout.contact') }}</h2>
            <address class="flex flex-col gap-x-10 gap-y-2 not-italic wrap-anywhere md:flex-row md:items-center" data-vani-footer-contact>
                @if ($contact['phone'])
                    <a href="{{ $contact['phone_href'] }}" class="text-xl font-semibold text-primary">{{ $contact['phone'] }}</a>
                @endif
                @if ($contact['email'])
                    <a href="mailto:{{ $contact['email'] }}" class="text-base text-primary">{{ $contact['email'] }}</a>
                @endif
                @if ($contact['address'])
                    <p class="max-w-sm">{!! nl2br(e($contact['address'])) !!}</p>
                @endif
            </address>
            @if ($contact['socials'] !== [])
                <ul class="flex flex-wrap gap-2" aria-label="{{ __('theme::layout.social') }}">
                    @foreach ($contact['socials'] as $social)
                        <li><a href="{{ $social['url'] }}" rel="noopener" target="_blank" class="inline-flex min-h-11 items-center rounded-[var(--radius-theme)] border border-border px-3.5 text-xs text-primary">{{ $social['network'] }}</a></li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    {{-- Điện thoại: accordion một cột; từ md: các cột (components/footer-section). --}}
    <div class="container"><div class="border-t border-border md:py-12">
        <div class="vani-footer-columns text-sm leading-6 text-muted md:grid md:grid-cols-2 md:items-start md:gap-x-8 md:gap-y-8 lg:grid-cols-[repeat(auto-fit,minmax(11rem,1fr))]">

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
        </div>
    </div></div>

    {{-- Footer bottom --}}
    <div class="container">
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 border-t border-border py-4 text-xs leading-5 md:py-5">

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
