@extends('theme::layouts.app')

@section('title', __('vani-pricing-campaign::texts.storefront.page_title'))

@section('content')
    <div class="mb-8 flex flex-wrap items-center justify-between gap-4">
        <h1 class="vani-page-title">{{ __('vani-pricing-campaign::texts.storefront.page_title') }}</h1>
        <form method="get" class="flex flex-wrap items-center gap-2 text-xs tracking-[0.12em] uppercase">
            <div class="flex overflow-hidden rounded-[var(--radius-theme)] border border-border">
                @foreach (['all' => 'filter_all', 'running' => 'filter_running', 'upcoming' => 'filter_upcoming'] as $key => $labelKey)
                    <a href="{{ $statusUrls[$key] }}"
                       class="inline-flex min-h-11 items-center px-3.5 py-2 transition-colors {{ ($status ?? 'all') === $key ? 'bg-primary text-surface' : 'bg-surface text-muted hover:bg-subtle hover:text-primary' }}">
                        {{ __('vani-pricing-campaign::texts.storefront.' . $labelKey) }}
                    </a>
                @endforeach
            </div>
            @if (($status ?? 'all') !== 'all')
                <input type="hidden" name="status" value="{{ $status }}" />
            @endif
            <x-theme::select bare name="sort" onchange="this.form.submit()" class="min-h-11 rounded-[var(--radius-theme)] border border-border bg-surface px-3 py-1.5 text-xs tracking-[0.1em] uppercase text-primary focus:border-primary" aria-label="{{ __('vani-pricing-campaign::texts.storefront.sort_label') }}">
                @foreach (['default' => 'sort_default', 'ending_soon' => 'sort_ending_soon', 'low_stock' => 'sort_low_stock'] as $key => $labelKey)
                    <option value="{{ $key }}" @selected(($sort ?? 'default') === $key)>{{ __('vani-pricing-campaign::texts.storefront.' . $labelKey) }}</option>
                @endforeach
            </x-theme::select>
        </form>
    </div>
    @forelse ($campaigns as $campaign)
        @include('vani-pricing-campaign::campaign', ['campaign' => $campaign])
    @empty
        <p class="rounded-[var(--radius-theme)] border border-border bg-subtle p-6 text-sm text-muted">{{ __('vani-pricing-campaign::texts.storefront.page_empty') }}</p>
    @endforelse
    <script src="{{ $scriptSrc }}" defer data-vani-campaign-script
            data-units="{{ json_encode(['d' => __('vani-pricing-campaign::texts.storefront.day'), 'h' => __('vani-pricing-campaign::texts.storefront.hour'), 'm' => __('vani-pricing-campaign::texts.storefront.minute'), 's' => __('vani-pricing-campaign::texts.storefront.second')]) }}"></script>
@endsection
