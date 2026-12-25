@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.sign_in'))

@section('content')
    <div class="vani-auth">
        <x-theme::page-title :title="__('theme::account.sign_in')" />
        {{-- app.js gửi JSON (window.vani.auth.login) — không tải lại trang. --}}
        @include('theme::partials.account-login-form', ['idPrefix' => 'vani-page-login', 'errorMessage' => $errors->first('business') ?: $errors->first('email') ?: $errors->first('password')])
        @includeWhen($phoneLogin ?? false, 'theme::partials.account-login-phone-link')
        <p class="mt-4 text-center text-sm">{{ __('theme::account.no_account_yet') }} <a href="{{ vani_route('storefront.account.register') }}" class="font-medium underline">{{ __('theme::account.sign_up') }}</a></p>
        {{-- Phương thức đăng nhập khác do plugin thêm (OTP theo số điện thoại, mạng xã hội…). --}}
        <x-vani::hook-slot name="vani.storefront.account.login" />
    </div>
@endsection
