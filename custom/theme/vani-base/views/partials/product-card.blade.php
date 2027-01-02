@php($isList = ($style ?? 'grid') === 'list')
@php($colors = $isList ? [] : ($product['colors'] ?? []))
@php($canQuickAdd = ! $isList && $product['in_stock'] && $product['price'] !== null && empty($product['price_hidden']))
<article @class(['group vani-product-card' => true, 'flex items-start gap-3 border-b border-border pb-4 last:border-0' => $isList]) data-vani-motion="rise" data-vani-motion-item data-vani-product="{{ $product['slug'] }}">
    <div @class(['relative min-w-0' => true, 'flex flex-1 items-start gap-3' => $isList])>
        {{-- $productFrame do ProductFrameComposer dựng từ tỉ lệ ảnh sản phẩm của cửa hàng. --}}
        <div @class(['vani-product-card-media relative overflow-hidden rounded-theme bg-subtle' => true, 'aspect-2/3' => ! $isList, 'w-20 shrink-0 sm:w-28' => $isList]) @if ($isList) style="aspect-ratio: {{ $productFrame['aspect'] }}" @endif>
            @if ($product['image_url'])
                @include('theme::partials.image', ['src' => $product['image_url'], 'srcset' => $product['image_srcset'] ?? null, 'alt' => '', 'layout' => $layout ?? [null, 4, 2], 'width' => $productFrame['card']['width'], 'height' => $productFrame['card']['height'], 'class' => 'h-full w-full object-cover', 'loading' => $loading ?? 'lazy'])
                @if (! empty($product['hover_image']['url']))
                    @include('theme::partials.image', ['src' => $product['hover_image']['url'], 'srcset' => $product['hover_image']['srcset'] ?? null, 'layout' => $layout ?? [null, 4, 2], 'width' => $productFrame['card']['width'], 'height' => $productFrame['card']['height'], 'class' => 'h-full w-full object-cover', 'hoverOnly' => true])
                @endif
            @endif
            <div @class(['pointer-events-none absolute inset-x-1 top-1 z-10 flex items-start sm:inset-x-2 sm:gap-1.5 sm:top-2', 'flex-col-reverse' => $isList])>
                <div class="hidden min-w-0 max-w-full flex-wrap items-start gap-1.5 has-[>*]:flex">
                    @unless ($product['in_stock'])
                        <x-vani::product-card-label :text="($product['availability_status'] ?? null) === 'not_in_market' ? __('theme::product.not_in_market') : __('theme::product.out_of_stock')" data-vani-stock-label="out-of-stock" />
                    @endunless
                    @include('theme::partials.badges', ['badges' => $product['badges'] ?? []])
                    <x-vani::hook-slot name="vani.storefront.plp.card_badges" :args="[$product]" class="contents" />
                </div>
                <x-vani::hook-slot name="vani.storefront.plp.card_badges.right" :args="[$product]" class="pointer-events-auto ms-auto flex max-w-full shrink-0 flex-col items-end gap-1.5" />
            </div>
            @if ($canQuickAdd)
                <button type="button" class="vani-quick-add" data-vani-quick-add aria-haspopup="dialog" aria-label="{{ __('theme::product.quick_add_name', ['name' => $product['name']]) }}" title="{{ __('theme::product.quick_add') }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 21H6a2 2 0 0 1-2-2.2L5.2 8h13.6l.5 4.5M8.5 10.5V7a3.5 3.5 0 0 1 7 0v3.5M18.5 16v6M15.5 19h6"/></svg>
                </button>
            @endif
        </div>
        <div @class(['flex min-w-0 flex-col gap-1 wrap-anywhere' => true, 'pt-3 md:pt-4 [&_h3]:min-h-[1.25lh]' => ! $isList])>
            @if ($product['brand'])
                <p class="vani-overline text-muted">{{ $product['brand']['name'] }}</p>
            @endif
            <h3 @class(['text-sm leading-snug font-normal text-foreground sm:text-[15px]', 'mt-[1.28125rem]' => ! $isList && ! $product['brand']])>
                <a class="vani-product-card-link" href="{{ vani_route('storefront.product', $product['slug']) }}"><span class="vani-hover-underline">{{ $product['name'] }}</span></a>
            </h3>
            <p class="text-sm leading-snug tabular-nums">@include('theme::partials.price', ['price' => $product['price'], 'product' => $product])</p>
            @if ($colors !== [])
                <div class="relative z-1 -ms-1 flex items-center" role="group" aria-label="{{ trans_choice('theme::product.color_count', count($colors)) }}">
                    @foreach (array_slice($colors, 0, 5) as $color)
                        <button type="button" class="vani-swatch" data-vani-swatch data-sku="{{ $color['sku'] ?? '' }}" data-image="{{ $color['image_url'] ?? '' }}" aria-pressed="false" aria-label="{{ $color['name'] }}" title="{{ $color['name'] }}">
                            <span style="background: {{ $color['hex'] ?? 'center/cover url("'.($color['image_url'] ?? '').'")' }}"></span>
                        </button>
                    @endforeach
                    @if (count($colors) > 5)
                        <span class="ms-1 text-xs tabular-nums text-muted" aria-hidden="true">+{{ count($colors) - 5 }}</span>
                    @endif
                </div>
            @endif
        </div>
    </div>
    <x-vani::hook-slot name="vani.storefront.plp.card.actions" :args="[$product]" @class(['flex shrink-0 flex-wrap items-start gap-2', 'mt-2' => ! $isList]) />
</article>
