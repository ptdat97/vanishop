<div data-vani-consent hidden role="region" aria-label="{{ __('vani-tracking-pixels::storefront.cookie_consent') }}"
     class="fixed inset-x-0 bottom-0 z-50 border-t border-border bg-surface p-4 text-sm shadow-none">
    <div class="mx-auto flex container flex-wrap items-center gap-3">
        <p class="flex-1 text-foreground">{{ $text }}</p>
        <button type="button" data-vani-consent-deny class="vani-button-outline vani-button-sm">{{ __('vani-tracking-pixels::storefront.decline') }}</button>
        <button type="button" data-vani-consent-accept class="vani-button vani-button-sm">{{ __('vani-tracking-pixels::storefront.accept') }}</button>
    </div>
</div>
