@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.delete_account'))

@section('content')
    <div class="grid gap-8 md:grid-cols-[12rem_1fr]">
        @include('theme::partials.account-menu')
        <section class="max-w-lg">
            <h1 class="mb-4 text-2xl font-semibold">{{ __('theme::account.delete_account') }}</h1>
            <div class="mb-6 space-y-2 text-sm text-slate-600">
                <p>{{ __('theme::account.deletion_effects') }}</p>
                <p>{{ __('theme::account.deletion_orders_kept') }}</p>
            </div>

            @if ($blockers !== [])
                <div role="alert" class="rounded-[var(--radius-theme)] border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    <p class="font-medium">{{ __('theme::account.deletion_blocked_intro') }}</p>
                    <ul class="mt-2 list-inside list-disc">
                        @foreach ($blockers as $blocker)
                            <li>{{ $blocker['label'] }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-2">{{ __('theme::account.deletion_wait_hint') }} <a href="{{ vani_route('storefront.account.orders') }}" class="underline">{{ __('theme::account.view_orders') }}</a>.</p>
                </div>
            @elseif (! $customer->hasPassword)
                {{-- Tài khoản chưa có mật khẩu (OTP/mạng xã hội): xác nhận bằng mã một lần gửi qua email hoặc SMS. --}}
                <x-theme::error name="business" class="mb-3" />
                @if ($codeSent)
                    <form action="{{ vani_route('storefront.account.delete.confirm') }}" method="post" class="space-y-3" data-deletion-code-form>
                        @csrf
                        <x-theme::field for="code" :label="__('theme::account.enter_deletion_code')">
                            <x-theme::input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required />
                        </x-theme::field>
                        <div class="flex flex-wrap items-center gap-3">
                            <x-theme::button type="submit" variant="danger">{{ __('theme::account.permanently_delete_my_account') }}</x-theme::button>
                            <a href="{{ vani_route('storefront.account.profile') }}" class="text-sm underline">{{ __('theme::account.no_keep_my_account') }}</a>
                        </div>
                    </form>
                @endif
                <form action="{{ vani_route('storefront.account.delete.code') }}" method="post" class="{{ $codeSent ? 'mt-4' : '' }}">
                    @csrf
                    @unless ($codeSent)<p class="mb-3 text-sm">{{ __('theme::account.deletion_code_intro') }}</p>@endunless
                    @if ($codeSent)
                        <button type="submit" class="text-sm underline">{{ __('theme::account.resend_deletion_code') }}</button>
                    @else
                        <x-theme::button type="submit" variant="outline">{{ __('theme::account.send_deletion_code') }}</x-theme::button>
                    @endif
                </form>
            @else
                <form action="{{ vani_route('storefront.account.delete.confirm') }}" method="post" class="space-y-3">
                    @csrf
                    <x-theme::error name="business" />
                    <x-theme::field for="password" :label="__('theme::account.enter_password_confirm')">
                        <x-theme::input id="password" name="password" type="password" autocomplete="current-password" required />
                    </x-theme::field>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-theme::button type="submit" variant="danger">{{ __('theme::account.permanently_delete_my_account') }}</x-theme::button>
                        <a href="{{ vani_route('storefront.account.profile') }}" class="text-sm underline">{{ __('theme::account.no_keep_my_account') }}</a>
                    </div>
                </form>
            @endif
        </section>
    </div>
@endsection
