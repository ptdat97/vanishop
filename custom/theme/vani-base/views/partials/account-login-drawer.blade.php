<x-theme::drawer id="vani-account-login" :title="__('theme::account.sign_in')" class="vani-offcanvas" data-vani-account-login-drawer>
    <div class="flex-1 overflow-y-auto px-5 py-6 sm:px-6">
        @include('theme::partials.account-login-form', ['idPrefix' => 'vani-drawer-login', 'csrf' => false])
        @includeWhen($shell['account']['phone_login'] ?? false, 'theme::partials.account-login-phone-link')
        <p class="mt-4 text-center text-sm">{{ __('theme::account.no_account_yet') }} <a href="{{ vani_route('storefront.account.register') }}" class="font-medium underline">{{ __('theme::account.sign_up') }}</a></p>
        <x-vani::hook-slot name="vani.storefront.account.login" />
    </div>
</x-theme::drawer>
