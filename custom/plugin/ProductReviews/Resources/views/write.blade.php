@extends('theme::layouts.app')

@section('title', __('vani-product-reviews::storefront.write'))

@section('content')
    <div class="mx-auto max-w-2xl">
        <x-theme::page-title :title="__('vani-product-reviews::storefront.write')" />
        @if ($items === [])
            <x-theme::empty-state :message="__('vani-product-reviews::storefront.link_invalid')" />
        @else
            <ul class="divide-y divide-border">
                @foreach ($items as $item)
                    @include('vani-product-reviews::item', ['open' => $item['can_review'] && $loop->first])
                @endforeach
            </ul>
        @endif
    </div>
    @if ($scriptSrc !== '')
        <script src="{{ $scriptSrc }}" defer data-vani-product-reviews-script></script>
    @endif
@endsection
