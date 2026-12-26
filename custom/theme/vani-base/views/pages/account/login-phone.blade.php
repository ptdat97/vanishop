@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.phone_login_title'))

@section('content')
    <div class="vani-auth">
        @if ($phone === null)
            <x-theme::page-title :title="__('theme::account.phone_login_title')">{{ __('theme::account.phone_login_intro') }}</x-theme::page-title>
            <form action="{{ vani_route('storefront.account.login.phone.code') }}" method="post" class="space-y-5">
                @csrf
                <x-theme::field for="phone" :label="__('theme::common.phone_number')">
                    <x-theme::input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" required value="{{ old('phone') }}" />
                </x-theme::field>
                <x-theme::button type="submit" block>{{ __('theme::account.phone_login_send') }}</x-theme::button>
            </form>
        @else
            <x-theme::page-title :title="__('theme::account.register_otp_title')">{{ __('theme::account.register_otp_sent', ['phone' => vani_phone($phone)]) }}</x-theme::page-title>
            <form action="{{ vani_route('storefront.account.login.phone.verify') }}" method="post" class="space-y-5">
                @csrf
                <x-theme::field for="code" :label="__('theme::account.register_otp_code')">
                    <x-theme::input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required :autofocus="$terms === null" value="{{ old('code') }}" class="tabular-nums" />
                </x-theme::field>
                @if ($terms !== null)
                    <x-theme::accept-terms :documents="$terms" />
                @endif
                <x-theme::button type="submit" block>{{ __('theme::account.sign_in') }}</x-theme::button>
            </form>
            <form action="{{ vani_route('storefront.account.login.phone.code') }}" method="post" class="mt-4 flex flex-wrap items-center justify-center gap-x-5 text-sm">
                @csrf
                <input type="hidden" name="phone" value="{{ $phone }}">
                <button type="submit" class="inline-flex min-h-11 items-center tabular-nums underline disabled:text-muted disabled:no-underline" data-vani-resend="{{ $resendIn }}" data-label="{{ __('theme::account.resend_deletion_code') }}" data-wait-label="{{ __('theme::account.resend_code_wait') }}" @disabled($resendIn > 0)>{{ $resendIn > 0 ? __('theme::account.resend_code_wait', ['seconds' => $resendIn]) : __('theme::account.resend_deletion_code') }}</button>
                <a href="{{ vani_route('storefront.account.login.phone', ['change' => 1]) }}" class="inline-flex min-h-11 items-center underline">{{ __('theme::account.phone_login_change') }}</a>
            </form>
        @endif
        <p class="mt-4 text-center text-sm"><a href="{{ vani_route('storefront.account.login') }}" class="underline">{{ __('theme::account.phone_login_use_password') }}</a></p>
    </div>
@endsection
