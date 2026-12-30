{{-- Link giỏ dựng sẵn nhân viên gửi khách. $link: CartLink::preview (cùng dữ liệu với GET /cart-link của Storefront API) · $fields: tham số của link, gửi lại khi thêm vào giỏ. --}}
@extends('theme::layouts.app')

@section('title', __('theme::cart.link_title'))

@section('content')
    <x-theme::page-title :title="__('theme::cart.link_title')" />

    <div class="max-w-2xl" data-cart-link>
        <p class="mb-6 text-sm text-muted">{{ $link['addable'] ? __('theme::cart.link_intro') : __('theme::cart.link_none') }}</p>
        <ul class="divide-y divide-border border-y border-border">
            @foreach ($link['items'] as $item)
                <li class="flex items-start gap-4 py-5" data-cart-link-item="{{ $item['variant_id'] }}">
                    <div class="w-20 shrink-0 overflow-hidden rounded-theme bg-subtle {{ $item['issue'] === null ? '' : 'opacity-60' }}" style="aspect-ratio: {{ $productFrame['aspect'] }}">
                        @if ($item['product']['image_url'] ?? null)
                            <img src="{{ $item['product']['image_url'] }}" alt="" width="{{ $productFrame['card']['width'] }}" height="{{ $productFrame['card']['height'] }}" decoding="async" class="h-full w-full object-cover">
                        @endif
                    </div>
                    <div class="min-w-0 flex-1 text-sm wrap-anywhere">
                        @if ($item['product'])
                            <a href="{{ vani_route('storefront.product', ['slug' => $item['product']['slug'], 'sku' => $item['sku']]) }}" class="text-primary"><span class="vani-hover-underline">{{ $item['product']['name'] }}</span></a>
                            @if ($item['product']['variant_label'] !== '')<p class="mt-1 text-xs text-muted">{{ $item['product']['variant_label'] }}</p>@endif
                            @include('theme::partials.line-components', ['components' => $item['components']])
                        @else
                            <p class="text-muted">{{ __('theme::cart.product_no_longer_available') }}</p>
                        @endif
                        <p class="mt-1 text-xs text-muted">{{ __('theme::cart.link_quantity', ['count' => $item['quantity']]) }}</p>
                        @if ($item['issue'] !== null && $item['product'])<p class="mt-1 text-xs text-danger">{{ __('storefront::messages.issue_'.$item['issue']) }}</p>@endif
                    </div>
                    <p class="shrink-0 text-sm font-medium tabular-nums text-foreground">{{ $item['issue'] === null ? $item['line_total']['formatted'] : '—' }}</p>
                </li>
            @endforeach
        </ul>

        @if ($link['addable'])
            <p class="mt-5 flex items-baseline justify-between gap-4 text-sm">
                <span class="text-muted">{{ __('theme::cart.link_subtotal') }}</span>
                <strong class="font-medium tabular-nums text-foreground">{{ $link['subtotal']['formatted'] }}</strong>
            </p>
            @if ($link['voucher_code'] !== null)<p class="mt-2 text-xs text-muted">{{ __('theme::cart.link_voucher', ['code' => $link['voucher_code']]) }}</p>@endif
            @if (collect($link['items'])->contains(fn ($item) => $item['issue'] !== null))<p class="mt-2 text-xs text-muted">{{ __('theme::cart.link_skipped') }}</p>@endif
            <form action="{{ vani_route('storefront.cart.link.add') }}" method="post" class="mt-6">
                @csrf
                @foreach ($fields as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                <x-theme::button type="submit" variant="primary" size="xl" width="responsive">{{ __('theme::cart.link_add') }}</x-theme::button>
            </form>
        @else
            <x-theme::button variant="outline" :href="vani_route('storefront.home')" class="mt-6">{{ __('theme::cart.continue_shopping') }}</x-theme::button>
        @endif
    </div>
@endsection
