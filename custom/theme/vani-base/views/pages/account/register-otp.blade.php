@use('Modules\Shared\Support\LocalizedUrls')
@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.register_otp_title'))

@section('content')
    <div class="mx-auto max-w-sm">
        <x-theme::page-title :title="__('theme::account.register_otp_title')">
            {{ __('theme::account.register_otp_sent', ['phone' => $phone]) }}
            @if ($existingCustomer ?? false)<span class="mt-2 block" data-register-existing-customer>{{ __('theme::account.register_otp_existing') }}</span>@endif
        </x-theme::page-title>
        <form action="{{ LocalizedUrls::route('storefront.account.register.otp.verify') }}" method="post" class="space-y-3">
            @csrf
            <x-theme::field for="code" :label="__('theme::account.register_otp_code')">
                <x-theme::input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" required maxlength="10" class="tracking-widest" />
            </x-theme::field>
            <x-theme::button type="submit" block>{{ __('theme::account.register_otp_submit') }}</x-theme::button>
        </form>
        <p class="mt-4 text-center text-sm"><a href="{{ LocalizedUrls::route('storefront.account.register') }}" class="underline">{{ __('theme::account.register_otp_restart') }}</a></p>
    </div>
@endsection
