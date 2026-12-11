@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.forgot_password'))

@section('content')
    <div class="mx-auto max-w-sm">
        <h1 class="mb-2 text-2xl font-semibold">{{ __('theme::account.forgot_password') }}</h1>
        <p class="mb-6 text-sm text-slate-600">{{ __('theme::account.forgot_password_intro') }}</p>
        <form action="{{ vani_route('storefront.account.password.email') }}" method="post" class="space-y-3">
            @csrf
            <x-theme::field for="email" label="Email">
                <x-theme::input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required />
            </x-theme::field>
            <x-theme::button type="submit" block>{{ __('theme::account.send_reset_link') }}</x-theme::button>
        </form>
        <p class="mt-4 text-center text-sm"><a href="{{ vani_route('storefront.account.login') }}" class="underline">{{ __('theme::account.back_sign') }}</a></p>
    </div>
@endsection
