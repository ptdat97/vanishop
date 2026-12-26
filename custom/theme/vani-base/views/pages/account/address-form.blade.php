@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', $address ? __('theme::account.edit_address') : __('theme::account.add_address'))

@section('content')
    <x-theme::account-layout narrow>
        <x-theme::page-title :title="$address ? __('theme::account.edit_address') : __('theme::account.add_address')" />
        <form action="{{ $address ? vani_route('storefront.account.addresses.update', $address['id']) : vani_route('storefront.account.addresses.store') }}" method="post" class="space-y-3">
            @csrf
            @if ($address)
                @method('PUT')
            @endif
            @foreach ([['label', __('theme::account.label_home_office'), 'text', 'off', false], ['full_name', __('theme::common.recipient'), 'text', 'name', true], ['phone', __('theme::common.phone_number'), 'tel', 'tel', true]] as [$field, $label, $type, $autocomplete, $required])
                <x-theme::field :for="$field" :label="$label">
                    <x-theme::input :id="$field" :name="$field" :type="$type" :autocomplete="$autocomplete" :required="$required" value="{{ old($field, $field === 'phone' ? vani_phone($address['phone'] ?? null) : ($address[$field] ?? '')) }}" />
                </x-theme::field>
            @endforeach

            @if (count($format['countries']) > 1)
                <x-theme::field for="country_code" :label="__('theme::common.country')">
                    <x-theme::select id="country_code" name="country_code" autocomplete="country" data-address-country>
                        @foreach ($format['countries'] as $option)
                            <option value="{{ $option['country'] }}" @if ($option['directory']) data-directory @endif @if ($option['region_required']) data-region-required @endif @if ($option['postal_code']) data-postal-code @endif @if ($option['postal_code_required']) data-postal-code-required @endif @selected($option['country'] === $format['country'])>{{ $option['label'] }}</option>
                        @endforeach
                    </x-theme::select>
                </x-theme::field>
            @endif
            {{-- Ô theo nước: js/address-form.js bật nhóm đúng với nước vừa chọn. Nhóm đang tắt không gửi lên. --}}
            @php
                $values = [...($address ?? []), ...old()];
                $switchable = count($format['countries']) > 1;
            @endphp
            @if ($format['divisions'] !== null)
                <fieldset class="space-y-3" data-address-divisions="{{ $format['divisions']['country'] }}" @disabled(! $format['directory']) @if (! $format['directory']) hidden @endif>
                    @include('theme::partials.address-divisions', ['prefix' => null, 'divisions' => $format['divisions']])
                </fieldset>
            @endif
            @if ($switchable || ! $format['directory'])
                <fieldset class="space-y-3" data-address-free @disabled($format['directory']) @if ($format['directory']) hidden @endif>
                    @include('theme::partials.address-inputs', ['prefix' => null, 'fields' => ['city', 'region']])
                </fieldset>
            @endif
            @if ($switchable || $format['postal_code'])
                <fieldset data-address-postal-code @disabled(! $format['postal_code']) @if (! $format['postal_code']) hidden @endif>
                    @include('theme::partials.address-inputs', ['prefix' => null, 'fields' => ['postal_code']])
                </fieldset>
            @endif
            <x-theme::field for="street_line" :label="__('theme::common.street_address')">
                <x-theme::input id="street_line" name="street_line" type="text" autocomplete="address-line1" required value="{{ old('street_line', $address['street_line'] ?? '') }}" />
            </x-theme::field>
            <x-theme::checkbox name="is_default" value="1" :checked="old('is_default', $address['is_default'] ?? false)">{{ __('theme::account.set_as_default_address') }}</x-theme::checkbox>
            <div class="flex gap-3">
                <x-theme::button type="submit">{{ __('theme::account.save_address') }}</x-theme::button>
                <a href="{{ vani_route('storefront.account.addresses') }}" class="px-4 py-2 underline">{{ __('theme::account.cancel') }}</a>
            </div>
        </form>
    </x-theme::account-layout>
@endsection
