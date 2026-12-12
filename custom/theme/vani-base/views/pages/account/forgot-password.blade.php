@use('Modules\Shared\Support\LocalizedUrls')
@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.forgot_password'))

@section('content')
    <div class="mx-auto max-w-sm">
        <x-theme::page-title :title="__('theme::account.forgot_password')">{{ __('theme::account.forgot_password_intro') }}</x-theme::page-title>
        <form action="{{ LocalizedUrls::route('storefront.account.password.email') }}" method="post" class="space-y-3">
            @csrf
            <x-theme::field for="email" label="Email">
                <x-theme::input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required />
            </x-theme::field>
            <x-theme::button type="submit" block>{{ __('theme::account.send_reset_link') }}</x-theme::button>
        </form>
        <p class="mt-4 text-center text-sm"><a href="{{ LocalizedUrls::route('storefront.account.login') }}" class="underline">{{ __('theme::account.back_sign') }}</a></p>
    </div>
@endsection
