{{-- Cửa hàng đổi chính sách quan trọng: khách đọc bản mới (đúng bản được ghi lại) rồi đồng ý để dùng tiếp tài khoản. --}}
@extends('theme::layouts.app')
@section('bottom_nav', 'account')

@section('title', __('theme::account.terms_title'))

@section('content')
    <x-theme::account-layout>
        <x-theme::page-title :title="__('theme::account.terms_title')">
            <div class="space-y-2">
                <p>{{ __('theme::account.terms_intro', ['date' => vani_date($terms['published_at'])]) }}</p>
                @if ($terms['note'])<p>{{ __('theme::account.terms_note', ['note' => $terms['note']]) }}</p>@endif
            </div>
        </x-theme::page-title>
        <x-theme::error name="business" class="mb-4" />

        <div class="border-t border-border">
            @foreach ($terms['documents'] as $document)
                @if ($document['html'] === null)
                    <p class="border-b border-border py-3"><a href="{{ $document['url'] }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center underline underline-offset-4">{{ $document['label'] }}</a></p>
                @else
                    <details class="border-b border-border" data-policy-document>
                        <summary class="vani-summary min-h-14 py-3 font-medium">{{ $document['label'] }}<svg class="size-4 shrink-0 text-muted transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg></summary>
                        <div class="vani-prose max-w-prose pb-6">{!! $document['html'] !!}</div>
                    </details>
                @endif
            @endforeach
        </div>

        <form action="{{ vani_route('storefront.account.terms.accept') }}" method="post" class="mt-6 space-y-5">
            @csrf
            @method('PUT')
            <input type="hidden" name="version" value="{{ $terms['version'] }}">
            <x-theme::accept-terms />
            <x-theme::button type="submit">{{ __('theme::account.terms_accept') }}</x-theme::button>
        </form>

        <p class="mt-8 text-sm text-muted">{{ __('theme::account.terms_decline') }}</p>
        <p class="flex flex-wrap gap-x-5 text-sm">
            <a href="{{ vani_route('storefront.account.orders') }}" class="inline-flex min-h-11 items-center underline underline-offset-4">{{ __('theme::account.view_orders') }}</a>
            <a href="{{ vani_route('storefront.account.export') }}" class="inline-flex min-h-11 items-center underline underline-offset-4">{{ __('theme::account.terms_export') }}</a>
            <a href="{{ vani_route('storefront.account.delete') }}" class="inline-flex min-h-11 items-center underline underline-offset-4">{{ __('theme::account.delete_account') }}</a>
        </p>
    </x-theme::account-layout>
@endsection
