@use('Modules\Shared\Support\LocalizedUrls')
@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.sign_in'))

@section('content')
    <div class="mx-auto max-w-sm">
        <x-theme::page-title :title="__('theme::account.sign_in')" />
        {{-- app.js gửi JSON (window.vani.auth.login) — không tải lại trang. --}}
        <form action="{{ LocalizedUrls::route('storefront.account.authenticate') }}" method="post" class="space-y-3" data-vani-login>
            @csrf
            <x-theme::field for="email" label="Email">
                <x-theme::input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required />
            </x-theme::field>
            <x-theme::field for="password" :label="__('theme::account.password')">
                <x-slot:aside>
                    <a href="{{ LocalizedUrls::route('storefront.account.password.forgot') }}" class="text-sm underline">{{ __('theme::account.forgot_password_question') }}</a>
                </x-slot:aside>
                <x-theme::input id="password" name="password" type="password" autocomplete="current-password" required />
            </x-theme::field>
            <p role="alert" class="text-sm text-red-600" data-vani-form-error @if ($errors->any()) @else hidden @endif>{{ $errors->first('business') ?: $errors->first('email') ?: $errors->first('password') }}</p>
            <x-theme::button type="submit" block>{{ __('theme::account.sign_in') }}</x-theme::button>
        </form>
        <p class="mt-4 text-center text-sm">{{ __('theme::account.no_account_yet') }} <a href="{{ LocalizedUrls::route('storefront.account.register') }}" class="font-medium underline">{{ __('theme::account.sign_up') }}</a></p>
        {{-- Phương thức đăng nhập khác do plugin thêm (OTP theo số điện thoại, mạng xã hội…). --}}
        <x-vani::hook-slot name="vani.storefront.account.login" />
    </div>
@endsection
