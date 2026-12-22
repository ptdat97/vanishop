{{-- Lối tắt cuối menu cho khách đã mua. --}}
<div class="mt-auto flex gap-6 px-4 pt-4 pb-[calc(env(safe-area-inset-bottom)+1rem)] text-sm text-muted">
    <a href="{{ vani_route('storefront.account') }}" class="inline-flex min-h-11 items-center active:opacity-70">{{ __('theme::common.account') }}</a>
    <a href="{{ vani_route('storefront.track') }}" class="inline-flex min-h-11 items-center active:opacity-70">{{ __('theme::common.track_order') }}</a>
</div>
