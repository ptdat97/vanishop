@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.set_new_password'))

@section('content')
    <div class="vani-auth">
        <x-theme::page-title :title="__('theme::account.set_new_password')" />
        <form action="{{ vani_route('storefront.account.password.update-forgotten', ['token' => $token]) }}" method="post" class="space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="email" value="{{ $email }}">
            <x-theme::error name="business"><a href="{{ vani_route('storefront.account.password.forgot') }}" class="underline">{{ __('theme::account.send_new_link') }}</a></x-theme::error>
            <x-theme::error name="token" />
            <x-theme::error name="email" />
            <x-theme::field for="password" :label="__('theme::account.new_password_at_least_8')">
                <x-theme::input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required />
            </x-theme::field>
            <x-theme::field for="password_confirmation" :label="__('theme::account.confirm_new_password')">
                <x-theme::input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required />
            </x-theme::field>
            <x-theme::button type="submit" block>{{ __('theme::account.save_new_password') }}</x-theme::button>
        </form>
    </div>
@endsection
