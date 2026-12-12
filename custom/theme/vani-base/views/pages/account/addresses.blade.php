@use('Modules\Shared\Support\LocalizedUrls')
@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.addresses'))

@section('content')
    <x-theme::account-layout>
        <x-theme::page-title :title="__('theme::common.delivery_address')">
            <x-slot:actions>
                <x-theme::button variant="outline" size="sm" :href="LocalizedUrls::route('storefront.account.addresses.create')">{{ __('theme::account.add_address') }}</x-theme::button>
            </x-slot:actions>
        </x-theme::page-title>
        @forelse ($addresses as $address)
            <div class="mb-3 rounded-[var(--radius-theme)] border border-slate-200 p-4 text-sm" data-address="{{ $address['id'] }}">
                <p class="font-medium">
                    @if (! empty($address['label']))<span class="mr-1 rounded bg-slate-100 px-2 py-0.5 text-xs">{{ $address['label'] }}</span>@endif
                    {{ $address['full_name'] ?? '' }} · {{ $address['phone_display'] }}@if (! empty($address['is_default'])) <span class="text-xs text-accent">{{ __('theme::account.default') }}</span>@endif
                </p>
                <p class="text-slate-600">{{ $address['street_line'] ?? '' }}, {{ $address['ward_name'] ?? '' }}, {{ $address['province_name'] ?? '' }}</p>
                <div class="mt-2 flex flex-wrap gap-4">
                    <a href="{{ LocalizedUrls::route('storefront.account.addresses.edit', $address['id']) }}" class="underline">{{ __('theme::account.edit') }}</a>
                    @if (empty($address['is_default']))
                        <form action="{{ LocalizedUrls::route('storefront.account.addresses.default', $address['id']) }}" method="post">
                            @csrf
                            <button type="submit" class="underline">{{ __('theme::account.make_default') }}</button>
                        </form>
                    @endif
                    <form action="{{ LocalizedUrls::route('storefront.account.addresses.destroy', $address['id']) }}" method="post" data-confirm="{{ __('theme::account.delete_address') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-red-600 underline">{{ __('theme::common.remove') }}</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="text-sm text-slate-500">{{ __('theme::account.no_addresses_yet_add_one') }}</p>
        @endforelse
        <x-vani::hook-slot name="vani.storefront.account.addresses" :args="[$addresses]" />
    </x-theme::account-layout>
@endsection
