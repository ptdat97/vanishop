@extends('theme::layouts.app')

@section('title', __('vani-back-in-stock::storefront.unsubscribe.title'))

@section('content')
    <div class="mx-auto max-w-lg px-4 py-16 text-center" data-vani-bis-unsubscribe="{{ $unsubscribeUrl }}"
         data-done="{{ __('vani-back-in-stock::storefront.unsubscribe.done') }}" data-failed="{{ __('vani-back-in-stock::storefront.not_found') }}">
        <x-theme::page-title :title="__('vani-back-in-stock::storefront.unsubscribe.title')" />
        <p class="mt-4 text-sm" role="status" data-bis-message>{{ __('vani-back-in-stock::storefront.unsubscribe.question') }}</p>
        <div class="mt-6">
            <x-theme::button variant="primary" data-bis-confirm>{{ __('vani-back-in-stock::storefront.unsubscribe.confirm') }}</x-theme::button>
        </div>
    </div>
    @if ($scriptSrc !== '')
        <script src="{{ $scriptSrc }}" defer data-vani-back-in-stock-script></script>
    @endif
@endsection
