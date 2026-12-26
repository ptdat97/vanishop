@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.profile'))

@section('content')
    <x-theme::account-layout narrow>
        <x-theme::page-title :title="__('theme::account.profile')" />
        <form action="{{ vani_route('storefront.account.profile.update') }}" method="post" class="space-y-3">
            @csrf
            @method('PUT')
            <x-theme::field :label="__('theme::common.phone_number')">
                <p class="mt-1 tabular-nums text-muted">{{ vani_phone($customer->phone) ?: '—' }}</p>
                @if ($canVerifyPhone && ! $phoneCodeSent)
                    <p class="mt-1 text-xs text-gold" data-phone-unverified>
                        {{ __('theme::account.phone_not_verified_yet') }}
                        <button type="submit" form="send-phone-code" class="underline underline-offset-4">{{ __('theme::account.send_phone_code') }}</button>
                    </p>
                @endif
            </x-theme::field>
            <x-theme::field for="full_name" :label="__('theme::common.full_name')">
                <x-theme::input id="full_name" name="full_name" type="text" autocomplete="name" required value="{{ old('full_name', $customer->fullName) }}" />
            </x-theme::field>
            <x-theme::field for="email" label="Email">
                <x-theme::input id="email" name="email" type="email" autocomplete="email" value="{{ old('email', $customer->email) }}" />
                @if ($customer->email && ! $customer->emailVerified)
                    {{-- Nút gửi lại thuộc form riêng (không lồng form) — thuộc tính `form`. --}}
                    <p class="mt-1 text-xs text-gold" data-email-unverified>
                        {{ __('theme::account.email_not_verified_yet') }}
                        <button type="submit" form="resend-email-verification" class="underline underline-offset-4">{{ __('theme::account.resend_verification_link') }}</button>
                    </p>
                @endif
            </x-theme::field>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-theme::field for="birth_date" :label="__('theme::account.date_birth')">
                    <x-theme::input id="birth_date" name="birth_date" type="date" autocomplete="bday" value="{{ old('birth_date', $customer->birthDate) }}" />
                </x-theme::field>
                <x-theme::field for="gender" :label="__('theme::account.gender')">
                    <x-theme::select id="gender" name="gender">
                        <option value="">—</option>
                        @foreach (['female' => __('theme::account.female'), 'male' => 'Nam', 'other' => __('theme::account.other')] as $value => $label)
                            <option value="{{ $value }}" @selected(old('gender', $customer->gender) === $value)>{{ $label }}</option>
                        @endforeach
                    </x-theme::select>
                </x-theme::field>
            </div>
            <x-theme::button type="submit">{{ __('theme::account.save_profile') }}</x-theme::button>
        </form>
        @if ($customer->email && ! $customer->emailVerified)
            <form id="resend-email-verification" action="{{ vani_route('storefront.account.email.resend') }}" method="post" hidden>@csrf</form>
        @endif

        @if ($canVerifyPhone)
            <form id="send-phone-code" action="{{ vani_route('storefront.account.phone.code') }}" method="post" hidden>@csrf</form>
            @if ($phoneCodeSent)
                <form action="{{ vani_route('storefront.account.phone.verify') }}" method="post" class="mt-6 space-y-3 border-t border-border pt-6" data-phone-code-form>
                    @csrf
                    <p class="text-sm">{{ __('theme::account.register_otp_sent', ['phone' => vani_phone($customer->phone)]) }}</p>
                    <x-theme::field for="code" :label="__('theme::account.register_otp_code')">
                        <x-theme::input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required class="tabular-nums" />
                    </x-theme::field>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-theme::button type="submit" variant="outline">{{ __('theme::account.verify_phone') }}</x-theme::button>
                        <button type="submit" form="send-phone-code" class="inline-flex min-h-11 items-center text-sm underline">{{ __('theme::account.resend_deletion_code') }}</button>
                    </div>
                </form>
            @endif
        @endif

        <h2 class="vani-panel-title mb-4 mt-12 border-t border-border pt-6">{{ $customer->hasPassword ? __('theme::account.change_password') : __('theme::account.set_password') }}</h2>
        <p class="mb-4 text-sm text-muted">{{ __('theme::account.set_password_hint') }}</p>
        <form action="{{ vani_route('storefront.account.password.update') }}" method="post" class="space-y-3">
            @csrf
            @method('PUT')
            @if ($customer->hasPassword)
                <x-theme::field for="current_password" :label="__('theme::account.current_password')">
                    <x-theme::input id="current_password" name="current_password" type="password" autocomplete="current-password" required />
                </x-theme::field>
            @endif
            <x-theme::field for="password" :label="__('theme::account.new_password_at_least_8')">
                <x-theme::input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required />
            </x-theme::field>
            <x-theme::field for="password_confirmation" :label="__('theme::account.confirm_new_password')">
                <x-theme::input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required />
            </x-theme::field>
            <x-theme::button type="submit" variant="outline">{{ $customer->hasPassword ? __('theme::account.change_password') : __('theme::account.set_password') }}</x-theme::button>
        </form>

        <h2 class="vani-panel-title mb-4 mt-12 border-t border-border pt-6">{{ __('theme::account.marketing_title') }}</h2>
        <form action="{{ vani_route('storefront.account.marketing.update') }}" method="post" class="space-y-3" data-account-marketing>
            @csrf
            @method('PUT')
            <input type="hidden" name="channel" value="email">
            <input type="hidden" name="purpose" value="marketing">
            <input type="hidden" name="granted" value="0">
            <x-theme::checkbox name="granted" value="1" :checked="$marketingEmail ?? false">{{ __('theme::account.marketing_email_label') }}</x-theme::checkbox>
            <x-theme::button type="submit" variant="outline">{{ __('theme::account.save_preferences') }}</x-theme::button>
        </form>

        <h2 class="vani-panel-title mb-4 mt-12 border-t border-border pt-6">{{ __('theme::account.data_export_title') }}</h2>
        <p class="text-sm text-muted">{{ __('theme::account.data_export_intro') }} <a href="{{ vani_route('storefront.account.export') }}" class="underline underline-offset-4" download data-account-export>{{ __('theme::account.data_export_link') }}</a></p>

        <h2 class="vani-panel-title mb-4 mt-12 border-t border-border pt-6">{{ __('theme::account.delete_account') }}</h2>
        <p class="text-sm text-muted">{{ __('theme::account.deletion_intro') }} <a href="{{ vani_route('storefront.account.delete') }}" class="text-danger underline underline-offset-4">{{ __('theme::account.delete_account') }}</a></p>
        <x-vani::hook-slot name="vani.storefront.account.profile" :args="[$customer]" />
    </x-theme::account-layout>
@endsection
