{{-- Trang "Điểm thưởng" (spec §7.2): $summary, $ledger, $pages (link trang trước/sau) — cùng dữ liệu với Storefront API /x/vani-loyalty/me. --}}
@extends('theme::layouts.app')

@section('title', __('vani-loyalty::storefront.menu'))

@section('content')
    <div class="grid gap-8 md:grid-cols-[14rem_1fr]">
        @include('theme::partials.account-menu')
        <section class="space-y-6 text-sm" data-vani-loyalty-account>
            <h1 class="text-2xl font-semibold">{{ __('vani-loyalty::storefront.menu') }}</h1>
            <div class="grid gap-3 sm:grid-cols-3">
                <div class="rounded border border-border p-3">
                    <p class="text-slate-500">{{ __('vani-loyalty::storefront.tier') }}</p>
                    <p class="text-lg font-semibold" data-vani-loyalty-tier>{{ $summary['tier']['name'] ?? '—' }}</p>
                </div>
                <div class="rounded border border-border p-3">
                    <p class="text-slate-500">{{ __('vani-loyalty::storefront.available') }}</p>
                    <p class="text-lg font-semibold" data-vani-loyalty-available>{{ number_format($summary['available'], 0, ',', '.') }}</p>
                    <p class="text-slate-500">{{ __('vani-loyalty::storefront.worth', ['value' => $summary['available_value']['formatted']]) }}</p>
                </div>
                <div class="rounded border border-border p-3">
                    <p class="text-slate-500">{{ __('vani-loyalty::storefront.pending') }}</p>
                    <p class="text-lg font-semibold">{{ number_format($summary['pending'], 0, ',', '.') }}</p>
                    <p class="text-slate-500">{{ __('vani-loyalty::storefront.pending_help') }}</p>
                </div>
            </div>
            @if ($summary['next_tier'] !== null)
                <p>{{ __('vani-loyalty::storefront.next_tier', ['amount' => $summary['next_tier']['remaining']['formatted'], 'tier' => $summary['next_tier']['name']]) }}</p>
            @endif
            <p class="text-slate-500">{{ __('vani-loyalty::storefront.spend_12m', ['amount' => $summary['spend_12m']['formatted']]) }}</p>
            @foreach ($summary['expiring'] as $lot)
                <p class="text-amber-700">{{ __('vani-loyalty::storefront.expiring', ['points' => number_format($lot['points'], 0, ',', '.'), 'date' => \Illuminate\Support\Carbon::parse($lot['expires_at'])->format('d/m/Y')]) }}</p>
            @endforeach
            <p class="text-slate-500">{{ __('vani-loyalty::storefront.rules', ['unit' => $summary['rules']['earn_unit']['formatted'], 'value' => $summary['rules']['point_value']['formatted'], 'months' => $summary['rules']['expiry_months']]) }}</p>

            <div class="space-y-2">
                <h2 class="font-medium">{{ __('vani-loyalty::storefront.history') }}</h2>
                @forelse ($ledger['data'] as $entry)
                    <div class="flex justify-between gap-3 border-b border-border py-2">
                        <span>{{ \Illuminate\Support\Carbon::parse($entry['created_at'])->format('d/m/Y') }} · {{ $entry['label'] }}</span>
                        <span @class(['font-medium', 'text-emerald-700' => $entry['points'] > 0, 'text-slate-500' => $entry['bucket'] === 'pending'])>{{ ($entry['points'] > 0 ? '+' : '−').number_format(abs($entry['points']), 0, ',', '.') }}</span>
                    </div>
                @empty
                    <p class="text-slate-500">{{ __('vani-loyalty::storefront.empty') }}</p>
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
        </section>
    </div>
@endsection
