@extends('theme::layouts.app')

@section('title', __('theme::common.brands'))
@section('description', __('theme::catalog.brands_intro'))

@section('content')
    {{-- Đầu trang: plugin trả nội dung ở slot brands.header (vd. banner) thì thay phần đầu mặc định của theme. --}}
    <x-vani::hook-slot name="vani.storefront.brands.header" :args="[$brandGroups]">
        @include('theme::partials.page-header', ['titleId' => 'brands-title', 'heading' => __('theme::common.brands'), 'intro' => __('theme::catalog.brands_intro')])
    </x-vani::hook-slot>
    <x-vani::hook-slot name="vani.storefront.brands.before_list" :args="[$brandGroups]" />
    {{-- Nhóm theo chữ cái đầu (§3.5-3): thanh chữ cái nhảy tới nhóm, không cần JS. --}}
    <nav id="brand-list" aria-label="{{ __('theme::catalog.by_letter') }}" class="mb-8 scroll-mt-24 flex flex-wrap gap-1.5 text-xs tabular-nums" data-brand-letters>
        @foreach (array_keys($brandGroups) as $letter)
            <a href="#brands-{{ $loop->index }}" class="inline-grid min-h-11 min-w-11 place-items-center rounded-[var(--radius-theme)] px-2.5 font-medium transition-colors hover:bg-subtle">{{ $letter }}</a>
        @endforeach
    </nav>
    @foreach ($brandGroups as $letter => $group)
        <section id="brands-{{ $loop->index }}" class="mb-10" data-brand-letter="{{ $letter }}">
            <h2 class="vani-section-title mb-4 border-b border-border pb-2" data-vani-motion="rise">{{ $letter }}</h2>
            <ul class="grid grid-cols-2 gap-4 md:grid-cols-4" data-vani-motion-stagger>
                @foreach ($group as $brand)
                    <li data-vani-motion-item>
                        <a href="{{ vani_route('storefront.brand', $brand['slug']) }}" class="block rounded-[var(--radius-theme)] p-5 text-center text-sm transition-colors hover:bg-subtle" data-vani-motion-hover>
                            @if ($brand['logo_url'])
                                <img src="{{ $brand['logo_url'] }}" @if (! empty($brand['logo_srcset'])) srcset="{{ $brand['logo_srcset'] }}" sizes="112px" @endif alt="" width="112" height="48" class="mx-auto mb-2 w-28 h-12 max-w-full object-contain" loading="lazy">
                            @endif
                            {{ $brand['name'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
    @if ($brandGroups === [])
        <x-theme::empty-state :message="__('theme::catalog.no_brands')" />
    @endif
    <x-vani::hook-slot name="vani.storefront.brands.after_list" :args="[$brandGroups]" />

    @if ($suggestedProducts !== [])
        <section class="mt-14" aria-labelledby="suggested-products-title" data-suggested-products>
            <div class="mb-5">
                <p class="vani-overline text-muted">{{ __('theme::catalog.picked_for_you') }}</p>
                <h2 id="suggested-products-title" class="vani-section-title mt-2">{{ __('theme::catalog.recommended_products') }}</h2>
            </div>
            @include('theme::partials.product-grid', ['products' => $suggestedProducts, 'stagger' => true])
        </section>
    @endif
@endsection
