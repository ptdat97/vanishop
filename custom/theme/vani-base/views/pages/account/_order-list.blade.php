@use('Modules\Shared\Support\LocalizedUrls')
@if ($orders === [])
    <p class="text-sm text-slate-500">{{ __('theme::account.no_orders_yet') }}</p>
@else
    <ul class="divide-y divide-slate-200 border-y border-slate-200 text-sm">
        @foreach ($orders as $order)
            <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                <a href="{{ LocalizedUrls::route('storefront.account.order', $order['id']) }}" class="font-medium underline">{{ $order['number'] }}</a>
                <span class="text-slate-500">{{ $order['placed_at_label'] }}</span>
                <span>{{ $order['status'] }}</span>
                <span class="font-medium">{{ $order['total']['formatted'] ?? '' }}</span>
            </li>
        @endforeach
    </ul>
@endif
<x-vani::hook-slot name="vani.storefront.account.orders" :args="[$orders]" />
