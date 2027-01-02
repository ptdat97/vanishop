{{-- Storefront footer: từ lg cột logo và liên hệ bên trái, các cột menu bên phải; nhỏ hơn thì cột này nằm trên. Dưới cùng là dòng bản quyền. Màu nền tối đặt bằng token ở css/app.css (.vani-site-footer). --}}
<a href="#" class="mt-16 flex min-h-12 items-center justify-center gap-2 bg-subtle text-sm" data-vani-to-top>{{ __('theme::layout.back_to_top') }}<x-theme::icon name="arrow-up" class="size-4 shrink-0" /></a>
<footer class="vani-site-footer bg-background text-muted">

    @php($contact = $shell['contact'])
    <div class="container md:py-10 lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,3fr)] lg:gap-x-12">
        {{-- md: ba cột thẳng với lưới menu bên dưới (logo · liên hệ · mạng xã hội); lg: xếp dọc trong một cột. --}}
        <div class="space-y-4 py-8 md:grid md:grid-cols-3 md:items-start md:gap-x-8 md:space-y-0 md:pt-0 lg:block lg:space-y-5 lg:pb-0">
            {{-- Cùng logo với đầu trang, đảo màu để nổi trên nền tối. --}}
            <div>
                <a href="{{ vani_route('storefront.home') }}" class="inline-flex wrap-anywhere font-serif text-2xl font-semibold text-primary" data-vani-footer-logo>
                    @if ($shell['logo'])
                        <img src="{{ $shell['logo'] }}" alt="{{ config('app.name') }}" loading="lazy" class="max-h-12 max-w-48 object-contain invert">
                    @else
                        {{ config('app.name') }}
                    @endif
                </a>
            </div>
            @if ($contact)
                <div>
                    <h2 class="sr-only">{{ __('theme::layout.contact') }}</h2>
                    <address class="flex flex-col items-start text-sm leading-6 not-italic wrap-anywhere" data-vani-footer-contact>
                        @if ($contact['address'])
                            <p class="mb-1 max-w-xs">{!! nl2br(e($contact['address'])) !!}</p>
                        @endif
                        @if ($contact['phone'])
                            <a href="{{ $contact['phone_href'] }}" class="font-semibold text-primary">{{ $contact['phone'] }}</a>
                        @endif
                        @if ($contact['email'])
                            <a href="mailto:{{ $contact['email'] }}">{{ $contact['email'] }}</a>
                        @endif
                    </address>
                </div>
                @if ($contact['socials'] !== [])
                    <ul class="flex flex-wrap gap-x-5 text-sm" aria-label="{{ __('theme::layout.social') }}">
                        @foreach ($contact['socials'] as $social)
                            <li><a href="{{ $social['url'] }}" rel="noopener" target="_blank" class="inline-flex min-h-(--footer-row-height) items-center text-primary underline decoration-border underline-offset-4 hover:decoration-current">{{ $social['network'] }}</a></li>
                        @endforeach
                    </ul>
                @endif
            @endif
        </div>

        {{-- Điện thoại: accordion một cột; từ md: các cột (components/footer-section). --}}
        <div class="vani-footer-columns border-t border-border text-sm leading-6 text-muted md:grid md:grid-cols-3 md:items-start md:gap-x-8 md:gap-y-6 md:pt-8 lg:grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] lg:border-t-0 lg:pt-0">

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
    </div>

    {{-- Plugin: thông tin chủ quản website, dấu chứng nhận --}}
    <x-vani::hook-slot name="vani.storefront.footer.before_bottom" />

    {{-- Footer bottom --}}
    <div class="container">
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 border-t border-border py-4 text-xs leading-5">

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
<x-vani::hook-slot name="vani.storefront.layout.footer.after" />

{{-- Mobile bottom navigation --}}
@include('theme::partials.bottom-nav', [
    'current' => trim($__env->yieldContent('bottom_nav')),
])
