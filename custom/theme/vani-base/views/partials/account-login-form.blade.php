@props(['idPrefix' => 'vani-login', 'errorMessage' => null, 'csrf' => true])
<form action="{{ vani_route('storefront.account.authenticate') }}" method="post" class="space-y-5" data-vani-login>
    @if ($csrf)
        @csrf
    @endif
    <x-theme::field :for="$idPrefix . '-email'" label="Email">
        <x-theme::input :id="$idPrefix . '-email'" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required />
    </x-theme::field>
    <x-theme::field :for="$idPrefix . '-password'" :label="__('theme::account.password')">
        <x-slot:aside>
            <a href="{{ vani_route('storefront.account.password.forgot') }}" class="text-sm underline">{{ __('theme::account.forgot_password_question') }}</a>
        </x-slot:aside>
        <x-theme::input :id="$idPrefix . '-password'" name="password" type="password" autocomplete="current-password" required />
    </x-theme::field>
    <x-theme::checkbox name="remember" value="1" label-class="py-3">{{ __('theme::account.remember_me') }}</x-theme::checkbox>
    <p role="alert" class="text-xs text-danger" data-vani-form-error @if (! $errorMessage) hidden @endif>{{ $errorMessage }}</p>
    <x-theme::button type="submit" block>{{ __('theme::account.sign_in') }}</x-theme::button>
</form>
