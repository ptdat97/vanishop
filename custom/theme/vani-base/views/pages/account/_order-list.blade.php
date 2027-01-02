@if ($orders === [])
    <p class="text-sm text-muted">{{ __('theme::account.no_orders_yet') }}</p>
@else
    <ul class="divide-y divide-border border-b border-border text-sm">
        @foreach ($orders as $order)
            <li class="flex flex-wrap items-center justify-between gap-2 py-1.5 md:py-3.5">
                <a href="{{ vani_route('storefront.account.order', $order['id']) }}" class="inline-flex min-h-11 items-center font-semibold text-primary underline md:min-h-0 decoration-gold underline-offset-4">{{ $order['number'] }}</a>
                <span class="tabular-nums text-muted">{{ $order['placed_at_label'] }}</span>
                <span class="text-foreground">{{ $order['status'] }}</span>
                <span class="font-semibold tabular-nums text-foreground">{{ $order['total']['formatted'] ?? '' }}</span>
            </li>
        @endforeach
    </ul>
@endif
<x-vani::hook-slot name="vani.storefront.account.orders" :args="[$orders]" />
