@extends('theme::layouts.app')

@section('title', __('vani-back-in-stock::storefront.menu'))

@section('content')
    <x-theme::account-layout>
        <x-theme::page-title :title="__('vani-back-in-stock::storefront.menu')" />
        <div data-vani-bis-account="{{ $destroyUrl }}">
            <div @if ($items !== []) hidden @endif data-bis-empty>
                <x-theme::empty-state :message="__('vani-back-in-stock::storefront.empty')" />
            </div>
            <ul class="divide-y divide-border">
                @foreach ($items as $item)
                    <li class="flex items-start gap-4 py-4 text-sm" data-bis-item>
                        @if ($item['product'] !== null && $item['product']['image_url'])
                            <img src="{{ $item['product']['image_url'] }}" alt="" width="64" height="96" loading="lazy" class="aspect-[2/3] w-16 shrink-0 object-cover">
                        @endif
                        <div class="min-w-0 flex-1">
                            @if ($item['product'] !== null)
                                <a class="font-medium text-primary underline-offset-4 hover:underline" href="{{ vani_route('storefront.product', $item['product']['slug']) }}">{{ $item['product']['name'] }}</a>
                            @else
                                <span class="text-muted">{{ __('vani-back-in-stock::storefront.no_longer_available') }}</span>
                            @endif
                            @if ($item['subscription']->variant_label)
                                <p class="text-muted">{{ $item['subscription']->variant_label }}</p>
                            @endif
                            <p class="mt-1 text-xs text-muted">{{ $item['subscription']->status === 'waiting'
                                ? __('vani-back-in-stock::storefront.waiting_since', ['date' => vani_date($item['subscription']->created_at)])
                                : __('vani-back-in-stock::storefront.notified_at', ['date' => vani_date($item['subscription']->notified_at)]) }}</p>
                        </div>
                        @if ($item['subscription']->status === 'waiting')
                            <x-theme::button variant="link" class="min-h-11 shrink-0 text-xs text-muted" data-bis-cancel="{{ $item['subscription']->id }}">{{ __('vani-back-in-stock::storefront.cancel') }}</x-theme::button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
        @if ($scriptSrc !== '')
            <script src="{{ $scriptSrc }}" defer data-vani-back-in-stock-script></script>
        @endif
    </x-theme::account-layout>
@endsection
