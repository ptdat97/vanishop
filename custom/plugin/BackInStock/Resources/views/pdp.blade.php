{{--
    Form "Báo tôi khi có hàng" (đặc tả §2.1): ẩn cho tới khi khách chọn SKU đang hết hàng — back-in-stock.js. HTML giống nhau với
    mọi khách (trang cache CDN). $variants: SKU hết hàng => nhãn size/màu.
--}}
<section class="mt-6 border border-border p-4" data-vani-back-in-stock="{{ json_encode((object) $variants) }}"
         data-store-url="{{ $storeUrl }}" data-profile-url="{{ $profileUrl }}"
         data-title="{{ __('vani-back-in-stock::storefront.title') }}" data-title-variant="{{ __('vani-back-in-stock::storefront.title_variant') }}"
         data-done="{{ __('vani-back-in-stock::storefront.done') }}" data-done-variant="{{ __('vani-back-in-stock::storefront.done_variant') }}"
         data-invalid="{{ __('vani-back-in-stock::storefront.invalid') }}" aria-labelledby="vani-bis-title" hidden>
    <h2 id="vani-bis-title" class="vani-panel-title text-primary" data-bis-title>{{ __('vani-back-in-stock::storefront.title') }}</h2>
    <form class="mt-3 space-y-3" data-bis-form>
        <p class="text-sm text-muted">{{ __('vani-back-in-stock::storefront.intro') }}</p>
        @if ($email)
            <x-theme::field for="vani-bis-email" :label="__('vani-back-in-stock::storefront.email')" :required="! $phone">
                <x-theme::input id="vani-bis-email" name="email" type="email" autocomplete="email" maxlength="190" :required="! $phone" />
            </x-theme::field>
        @endif
        @if ($phone)
            <x-theme::field for="vani-bis-phone" :label="__('vani-back-in-stock::storefront.phone')" :required="! $email" :hint="$email ? __('vani-back-in-stock::storefront.one_contact') : null">
                <x-theme::input id="vani-bis-phone" name="phone" type="tel" autocomplete="tel" maxlength="20" :required="! $email" />
            </x-theme::field>
        @endif
        <p class="vani-field-error" role="alert" data-bis-error hidden></p>
        <x-theme::button type="submit" variant="secondary" block>{{ __('vani-back-in-stock::storefront.submit') }}</x-theme::button>
    </form>
    <p class="mt-2 text-sm" role="status" data-bis-done></p>
</section>
@if ($scriptSrc !== '')
    <script src="{{ $scriptSrc }}" defer data-vani-back-in-stock-script></script>
@endif
