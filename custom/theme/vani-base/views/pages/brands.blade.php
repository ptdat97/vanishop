@extends('theme::layouts.app')

@section('title', __('theme::common.brands'))

@section('content')
    <x-theme::page-title :title="__('theme::common.brands')" />
    <x-vani::hook-slot name="vani.storefront.brands.before_list" :args="[$brandGroups]" />
    {{-- Nhóm theo chữ cái đầu (§3.5-3): thanh chữ cái nhảy tới nhóm, không cần JS. --}}
    <nav aria-label="{{ __('theme::catalog.by_letter') }}" class="mb-8 flex flex-wrap gap-1.5 text-xs tabular-nums" data-brand-letters>
        @foreach (array_keys($brandGroups) as $letter)
            <a href="#brands-{{ $loop->index }}" class="inline-grid min-h-11 min-w-11 place-items-center rounded-[var(--radius-theme)] border border-border px-2.5 font-medium transition-colors hover:border-primary hover:bg-subtle">{{ $letter }}</a>
        @endforeach
    </nav>
    @foreach ($brandGroups as $letter => $group)
        <section id="brands-{{ $loop->index }}" class="mb-10" data-brand-letter="{{ $letter }}">
            <h2 class="vani-section-title mb-4 border-b border-border pb-2" data-vani-motion="rise">{{ $letter }}</h2>
            <ul class="grid grid-cols-2 gap-4 md:grid-cols-4" data-vani-motion-stagger>
                @foreach ($group as $brand)
                    <li data-vani-motion-item>
                        <a href="{{ vani_route('storefront.brand', $brand['slug']) }}" class="block rounded-[var(--radius-theme)] border border-border bg-surface p-5 text-center text-sm transition-colors hover:border-primary" data-vani-motion-hover>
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
    <x-vani::hook-slot name="vani.storefront.brands.after_list" :args="[$brandGroups]" />
@endsection
