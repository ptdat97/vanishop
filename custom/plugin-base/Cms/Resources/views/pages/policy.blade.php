@extends('theme::layouts.app')

@section('title', $policy['title'])

@section('content')
    <article class="mx-auto max-w-3xl">
        @if ($policy['latest_url'] !== null)
            <p role="status" class="vani-alert vani-alert-warning mb-5" data-policy-outdated>
                {{ __('vani-cms::storefront.policy_outdated') }}
                <a href="{{ $policy['latest_url'] }}" class="underline">{{ __('vani-cms::storefront.policy_latest') }}</a>
            </p>
        @endif
        <h1 class="mb-2 text-3xl font-semibold">{{ $policy['title'] }}</h1>
        <p class="mb-6 text-sm">{{ __('vani-cms::storefront.policy_version', ['number' => $policy['version'], 'at' => vani_date($policy['published_at'])]) }}</p>
        {{-- HTML đã lọc lúc công bố (RichText). --}}
        <div class="vani-prose">{!! $policy['html'] !!}</div>
    </article>
@endsection
