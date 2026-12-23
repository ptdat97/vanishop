@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.addresses'))

@section('content')
    <x-theme::account-layout>
        <x-theme::page-title :title="__('theme::common.delivery_address')">
            <x-slot:actions>
                <x-theme::button variant="outline" size="sm" :href="vani_route('storefront.account.addresses.create')">{{ __('theme::account.add_address') }}</x-theme::button>
            </x-slot:actions>
        </x-theme::page-title>
        @forelse ($addresses as $address)
            <div class="mb-3 rounded-[var(--radius-theme)] bg-subtle p-4 text-sm" data-address="{{ $address['id'] }}">
                <p class="font-medium tabular-nums text-foreground">
                    @if (! empty($address['label']))<span class="mr-1.5 rounded-[var(--radius-theme)] bg-surface px-2 py-0.5 text-[11px] tracking-[0.08em] uppercase">{{ $address['label'] }}</span>@endif
                    {{ $address['full_name'] ?? '' }} · {{ vani_phone($address['phone'] ?? null) }}@if (! empty($address['is_default'])) <span class="ms-1 text-[11px] tracking-[0.1em] uppercase text-gold">{{ __('theme::account.default') }}</span>@endif
                </p>
                <p class="mt-1 text-muted">{{ $address['street_line'] ?? '' }}, {{ $address['ward_name'] ?? '' }}, {{ $address['province_name'] ?? '' }}</p>
                <div class="mt-1 flex flex-wrap gap-x-4 text-xs md:mt-3 md:gap-y-4 tracking-[0.08em] uppercase">
                    <a href="{{ vani_route('storefront.account.addresses.edit', $address['id']) }}" class="inline-flex min-h-11 items-center underline decoration-gold underline-offset-4 md:min-h-0">{{ __('theme::account.edit') }}</a>
                    @if (empty($address['is_default']))
                        <form action="{{ vani_route('storefront.account.addresses.default', $address['id']) }}" method="post">
                            @csrf
                            <button type="submit" class="inline-flex min-h-11 items-center uppercase underline decoration-gold underline-offset-4 md:min-h-0">{{ __('theme::account.make_default') }}</button>
                        </form>
                    @endif
                    <form action="{{ vani_route('storefront.account.addresses.destroy', $address['id']) }}" method="post" data-confirm="{{ __('theme::account.delete_address') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex min-h-11 items-center uppercase text-danger underline underline-offset-4 md:min-h-0">{{ __('theme::common.remove') }}</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="text-sm text-muted">{{ __('theme::account.no_addresses_yet_add_one') }}</p>
        @endforelse
        <x-vani::hook-slot name="vani.storefront.account.addresses" :args="[$addresses]" />
    </x-theme::account-layout>
@endsection
