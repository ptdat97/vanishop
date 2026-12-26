@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.sign_up'))

@section('content')
    <div class="vani-auth">
        <x-theme::page-title :title="__('theme::account.sign_up')" />
        @if ($sentTo)
            <x-theme::alert type="success" class="space-y-2">
                <p class="font-medium">{{ __('theme::account.check_inbox') }}</p>
                {{-- 0.5.197: email/SĐT đã có đơn với cửa hàng → giải thích vì sao vẫn phải xác minh (kể cả khi cửa hàng không bắt xác minh). --}}
                @if ($existingCustomer ?? false)
                    <p data-register-existing-customer>{{ __('theme::account.verification_sent_existing', ['email' => $sentTo]) }}</p>
                @else
                    <p>{{ __('theme::account.verification_sent', ['email' => $sentTo]) }}</p>
                @endif
                <p>{{ __('theme::account.email_not_received_hint') }}</p>
            </x-theme::alert>
        @else
            <form action="{{ vani_route('storefront.account.register.store') }}" method="post" class="space-y-5">
                @csrf
                <x-theme::error name="business" />
                <x-theme::field for="full_name" :label="__('theme::common.full_name')">
                    <x-theme::input id="full_name" name="full_name" type="text" autocomplete="name" value="{{ old('full_name') }}" required maxlength="120" />
                </x-theme::field>
                <x-theme::field for="email" label="Email">
                    <x-theme::input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required />
                </x-theme::field>
                <x-theme::field for="phone" :label="__('theme::common.phone_number')">
                    <x-theme::input id="phone" name="phone" type="tel" autocomplete="tel" inputmode="tel" value="{{ old('phone') }}" required maxlength="20" />
                </x-theme::field>
                <x-theme::field for="password" :label="__('theme::account.password_at_least_8_characters')">
                    <x-theme::input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required />
                </x-theme::field>
                <x-theme::field for="password_confirmation" :label="__('theme::account.confirm_password')">
                    <x-theme::input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required />
                </x-theme::field>
                @if ($terms !== null)
                    <x-theme::accept-terms :documents="$terms" />
                @endif
                <x-theme::checkbox name="marketing_email" value="1" :checked="old('marketing_email')">{{ __('theme::account.marketing_email_label') }}</x-theme::checkbox>
                <x-theme::button type="submit" block>{{ __('theme::account.sign_up') }}</x-theme::button>
            </form>
        @endif
        <p class="mt-4 text-center text-sm">{{ __('theme::account.already_have_account') }} <a href="{{ vani_route('storefront.account.login') }}" class="font-medium underline">{{ __('theme::account.sign_in') }}</a></p>
    </div>
@endsection
