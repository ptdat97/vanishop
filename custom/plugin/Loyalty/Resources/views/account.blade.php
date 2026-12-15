{{-- Trang "Điểm thưởng" (spec §7.2): $summary, $ledger, $pages (link trang trước/sau) — cùng dữ liệu với Storefront API /x/vani-loyalty/me. --}}
@extends('theme::layouts.app')

@section('title', __('vani-loyalty::storefront.menu'))

@section('content')
    <x-theme::account-layout class="space-y-6 text-sm" data-vani-loyalty-account>
        <x-theme::page-title :title="__('vani-loyalty::storefront.menu')" />
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-[var(--radius-theme)] border border-border bg-surface p-4">
                <p class="vani-overline text-muted">{{ __('vani-loyalty::storefront.tier') }}</p>
                <p class="mt-1 font-serif text-xl font-normal text-primary" data-vani-loyalty-tier>{{ $summary['tier']['name'] ?? '—' }}</p>
            </div>
            <div class="rounded-[var(--radius-theme)] border border-border bg-surface p-4">
                <p class="vani-overline text-muted">{{ __('vani-loyalty::storefront.available') }}</p>
                <p class="mt-1 text-lg font-medium tabular-nums text-primary" data-vani-loyalty-available>{{ number_format($summary['available'], 0, ',', '.') }}</p>
                <p class="mt-0.5 text-xs tabular-nums text-muted">{{ __('vani-loyalty::storefront.worth', ['value' => $summary['available_value']['formatted']]) }}</p>
            </div>
            <div class="rounded-[var(--radius-theme)] border border-border bg-surface p-4">
                <p class="vani-overline text-muted">{{ __('vani-loyalty::storefront.pending') }}</p>
                <p class="mt-1 text-lg font-medium tabular-nums text-primary">{{ number_format($summary['pending'], 0, ',', '.') }}</p>
                <p class="mt-0.5 text-xs text-muted">{{ __('vani-loyalty::storefront.pending_help') }}</p>
            </div>
        </div>
        @if ($summary['next_tier'] !== null)
            <p class="tabular-nums">{{ __('vani-loyalty::storefront.next_tier', ['amount' => $summary['next_tier']['remaining']['formatted'], 'tier' => $summary['next_tier']['name']]) }}</p>
        @endif
        <p class="tabular-nums text-muted">{{ __('vani-loyalty::storefront.spend_12m', ['amount' => $summary['spend_12m']['formatted']]) }}</p>
        @foreach ($summary['expiring'] as $lot)
            <p class="tabular-nums text-gold">{{ __('vani-loyalty::storefront.expiring', ['points' => number_format($lot['points'], 0, ',', '.'), 'date' => \Illuminate\Support\Carbon::parse($lot['expires_at'])->format('d/m/Y')]) }}</p>
        @endforeach
        <p class="text-xs text-muted">{{ __('vani-loyalty::storefront.rules', ['unit' => $summary['rules']['earn_unit']['formatted'], 'value' => $summary['rules']['point_value']['formatted'], 'months' => $summary['rules']['expiry_months']]) }}</p>

        <div class="space-y-2">
            <h2 class="vani-panel-title text-primary">{{ __('vani-loyalty::storefront.history') }}</h2>
            @forelse ($ledger['data'] as $entry)
                <div class="flex justify-between gap-3 border-b border-border py-2.5">
                    <span><span class="tabular-nums text-muted">{{ \Illuminate\Support\Carbon::parse($entry['created_at'])->format('d/m/Y') }}</span> · {{ $entry['label'] }}</span>
                    <span @class(['font-medium tabular-nums', 'text-olive' => $entry['points'] > 0, 'text-muted' => $entry['bucket'] === 'pending'])>{{ ($entry['points'] > 0 ? '+' : '−').number_format(abs($entry['points']), 0, ',', '.') }}</span>
                </div>
            @empty
                <p class="text-muted">{{ __('vani-loyalty::storefront.empty') }}</p>
            @endforelse
            @if ($pages['newer'] !== null || $pages['older'] !== null)
                <nav class="flex gap-3">
                    @if ($pages['newer'] !== null)
                        <a class="underline" href="{{ $pages['newer'] }}">{{ __('vani-loyalty::storefront.newer') }}</a>
                    @endif
                    @if ($pages['older'] !== null)
                        <a class="underline" href="{{ $pages['older'] }}">{{ __('vani-loyalty::storefront.older') }}</a>
                    @endif
                </nav>
            @endif
        </div>
    </x-theme::account-layout>
@endsection
