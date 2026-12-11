@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', $address ? __('theme::account.edit_address') : __('theme::account.add_address'))

@section('content')
    <div class="grid gap-8 md:grid-cols-[12rem_1fr]">
        @include('theme::partials.account-menu')
        <section class="max-w-lg">
            <h1 class="mb-6 text-2xl font-semibold">{{ $address ? __('theme::account.edit_address') : __('theme::account.add_address') }}</h1>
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

                @if ($provinces !== null)
                    <x-theme::field for="province_code" :label="__('theme::common.province_city')">
                        <x-theme::select id="province_code" name="province_code" required data-province-select data-wards-url="{{ url('/api/storefront/v1/address/provinces') }}">
                            <option value="">{{ __('theme::common.select_province') }}</option>
                            @foreach ($provinces as $province)
                                <option value="{{ $province['code'] }}" @selected(old('province_code', $address['province_code'] ?? '') === $province['code'])>{{ $province['name'] }}</option>
                            @endforeach
                        </x-theme::select>
                    </x-theme::field>
                    <x-theme::field for="ward_code" :label="__('theme::common.ward')">
                        <input type="search" hidden placeholder="{{ __('theme::common.search_ward_hint') }}" aria-label="{{ __('theme::common.search_ward') }}" aria-controls="ward_code" autocomplete="off" class="vani-input mt-1" data-ward-filter>
                        <x-theme::select id="ward_code" name="ward_code" required data-ward-select>
                            <option value="">{{ $wards === [] ? __('theme::common.select_province_first') : __('theme::common.select_ward') }}</option>
                            @foreach ($wards as $ward)
                                <option value="{{ $ward['code'] }}" @selected(old('ward_code', $address['ward_code'] ?? '') === $ward['code'])>{{ $ward['name'] }}</option>
                            @endforeach
                        </x-theme::select>
                    </x-theme::field>
                @else
                    @foreach ([['province_name', __('theme::common.province_city')], ['ward_name', __('theme::common.ward')]] as [$field, $label])
                        <x-theme::field :for="$field" :label="$label">
                            <x-theme::input :id="$field" :name="$field" required value="{{ old($field, $address[$field] ?? '') }}" />
                        </x-theme::field>
                    @endforeach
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
        </section>
    </div>
@endsection
