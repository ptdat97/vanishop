@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.sign_up'))

@section('content')
    <div class="mx-auto max-w-sm">
        <h1 class="mb-6 text-2xl font-semibold">{{ __('theme::account.sign_up') }}</h1>
        @if ($sentTo)
            <div role="status" class="space-y-2 rounded-[var(--radius-theme)] border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                <p class="font-medium">{{ __('theme::account.check_inbox') }}</p>
                {{-- 0.5.197: email/SĐT đã có đơn với cửa hàng → giải thích vì sao vẫn phải xác minh (kể cả khi cửa hàng không bắt xác minh). --}}
                @if ($existingCustomer ?? false)
                    <p data-register-existing-customer>{{ __('theme::account.verification_sent_existing', ['email' => $sentTo]) }}</p>
                @else
                    <p>{{ __('theme::account.verification_sent', ['email' => $sentTo]) }}</p>
                @endif
                <p class="text-emerald-800">{{ __('theme::account.email_not_received_hint') }}</p>
            </div>
        @else
            <form action="{{ vani_route('storefront.account.register.store') }}" method="post" class="space-y-3">
                @csrf
                @error('business')<p role="alert" class="text-sm text-red-600">{{ $message }}</p>@enderror
                <div>
                    <label for="full_name" class="block text-sm">{{ __('theme::common.full_name') }}</label>
                    <input id="full_name" name="full_name" type="text" autocomplete="name" value="{{ old('full_name') }}" required maxlength="120" class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                    @error('full_name')<p role="alert" class="text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="email" class="block text-sm">Email</label>
                    <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                    @error('email')<p role="alert" class="text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="phone" class="block text-sm">{{ __('theme::common.phone_number') }}</label>
                    <input id="phone" name="phone" type="tel" autocomplete="tel" inputmode="tel" value="{{ old('phone') }}" required maxlength="20" class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                    @error('phone')<p role="alert" class="text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password" class="block text-sm">{{ __('theme::account.password_at_least_8_characters') }}</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                    @error('password')<p role="alert" class="text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password_confirmation" class="block text-sm">{{ __('theme::account.confirm_password') }}</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                </div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="marketing_email" value="1" @checked(old('marketing_email')) class="mt-0.5">
                    <span>{{ __('theme::account.marketing_email_label') }}</span>
                </label>
                <button type="submit" class="w-full rounded-[var(--radius-theme)] bg-primary px-4 py-2 font-medium text-white">{{ __('theme::account.sign_up') }}</button>
            </form>
        @endif
        <p class="mt-4 text-center text-sm">{{ __('theme::account.already_have_account') }} <a href="{{ vani_route('storefront.account.login') }}" class="font-medium underline">{{ __('theme::account.sign_in') }}</a></p>
    </div>
@endsection
