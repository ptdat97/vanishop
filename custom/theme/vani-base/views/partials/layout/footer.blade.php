{{-- Storefront footer: từ lg cột liên hệ bên trái, các cột menu bên phải; nhỏ hơn thì liên hệ nằm trên. Dưới cùng là dòng bản quyền. Màu nền tối đặt bằng token ở css/app.css (.vani-site-footer). --}}
<a href="#" class="mt-16 flex min-h-12 items-center justify-center gap-2 bg-subtle text-sm" data-vani-to-top>{{ __('theme::layout.back_to_top') }}<x-theme::icon name="arrow-up" class="size-4 shrink-0" /></a>
<footer class="vani-site-footer bg-background text-muted">

    @php($contact = $shell['contact'])
    <div @class(['container md:py-10', 'lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,3fr)] lg:gap-x-12' => $contact])>
        @if ($contact)
            <div class="py-6 md:flex md:flex-wrap md:items-center md:justify-between md:gap-x-8 md:gap-y-3 md:pt-0 md:pb-8 lg:block lg:pb-0">
                <h2 class="vani-section-title text-primary">{{ __('theme::layout.contact') }}</h2>
                <address class="mt-2 flex flex-col not-italic wrap-anywhere md:mt-0 md:flex-row md:flex-wrap md:items-center md:gap-x-8 lg:mt-3 lg:flex-col lg:items-start" data-vani-footer-contact>
                    @if ($contact['phone'])
                        <a href="{{ $contact['phone_href'] }}" class="text-xl font-semibold text-primary">{{ $contact['phone'] }}</a>
                    @endif
                    @if ($contact['email'])
                        <a href="mailto:{{ $contact['email'] }}" class="text-base text-primary">{{ $contact['email'] }}</a>
                    @endif
                    @if ($contact['address'])
                        <p class="max-w-sm text-sm leading-6 max-md:mt-1 lg:mt-1">{!! nl2br(e($contact['address'])) !!}</p>
                    @endif
                </address>
                @if ($contact['socials'] !== [])
                    <ul class="mt-3 flex flex-wrap gap-2 md:mt-0 lg:mt-4" aria-label="{{ __('theme::layout.social') }}">
                        @foreach ($contact['socials'] as $social)
                            <li><a href="{{ $social['url'] }}" rel="noopener" target="_blank" class="inline-flex min-h-11 items-center rounded-[var(--radius-theme)] border border-border px-3.5 text-xs text-primary">{{ $social['network'] }}</a></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        {{-- Điện thoại: accordion một cột; từ md: các cột (components/footer-section). --}}
        <div @class(['vani-footer-columns text-sm leading-6 text-muted md:grid md:grid-cols-3 md:items-start md:gap-x-8 md:gap-y-6 lg:grid-cols-[repeat(auto-fit,minmax(9rem,1fr))]', 'border-t border-border md:pt-8 lg:border-t-0 lg:pt-0' => $contact])>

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

    {{-- Thông tin chủ quản website: bắt buộc công khai (Điều 4 Nghị định 248/2026/NĐ-CP); nhập ở Admin → Giao diện → Đầu & chân trang. --}}
    @if ($legal = $shell['legal'])
        <div class="container">
            <section class="flex flex-col gap-3 border-t border-border py-5 text-xs leading-5 md:flex-row md:items-center md:justify-between md:gap-8" aria-label="{{ __('theme::layout.legal_information') }}" data-vani-footer-legal>
                <div class="min-w-0 space-y-1 wrap-anywhere">
                    @if ($legal['name'])
                        <p class="text-sm font-semibold text-primary">{{ $legal['name'] }}</p>
                    @endif
                    @if ($legal['address'])
                        <p>{{ __('theme::layout.company_address', ['address' => $legal['address']]) }}</p>
                    @endif
                    @if ($legal['registration'])
                        {{-- Có ngày cấp hoặc nơi cấp = giấy chứng nhận của doanh nghiệp; không có = mã số thuế của hộ, cá nhân kinh doanh. --}}
                        <p>{{ $legal['registered_on'] || $legal['registered_by'] ? __('theme::layout.registration_certificate', ['number' => $legal['registration']]) : __('theme::layout.tax_code', ['number' => $legal['registration']]) }}@if ($legal['registered_on']), {{ __('theme::layout.registered_on', ['date' => vani_date($legal['registered_on'])]) }}@endif@if ($legal['registered_by']), {{ __('theme::layout.registered_by', ['place' => $legal['registered_by']]) }}@endif</p>
                    @endif
                    @if ($legal['representative'])
                        <p>{{ __('theme::layout.legal_representative', ['name' => $legal['representative']]) }}</p>
                    @endif
                </div>
                @if ($legal['moit_badge'])
                    <a href="{{ $legal['moit_url'] }}" target="_blank" rel="noopener" class="inline-flex min-h-11 w-fit shrink-0 items-center" data-vani-moit-badge><img src="{{ $legal['moit_badge'] }}" alt="{{ __('theme::layout.moit_confirmed') }}" loading="lazy" class="h-12 w-auto max-w-44 object-contain"></a>
                @elseif ($legal['moit_url'])
                    <a href="{{ $legal['moit_url'] }}" target="_blank" rel="noopener" class="inline-flex min-h-11 w-fit shrink-0 items-center gap-2 rounded-[var(--radius-theme)] border border-border px-3.5 text-primary"><x-theme::icon name="check" class="size-4 shrink-0" />{{ __('theme::layout.moit_confirmed') }}</a>
                @endif
            </section>
        </div>
    @endif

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

{{-- Mobile bottom navigation --}}
@include('theme::partials.bottom-nav', [
    'current' => trim($__env->yieldContent('bottom_nav')),
])
