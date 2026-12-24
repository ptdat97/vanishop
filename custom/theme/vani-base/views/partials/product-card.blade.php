@php($isList = ($style ?? 'grid') === 'list')
@php($colorCount = count($product['colors'] ?? []))
<article @class(['group vani-product-card' => true, 'flex items-start gap-3 border-b border-border pb-4 last:border-0' => $isList]) data-vani-motion="rise" data-vani-motion-item data-vani-product="{{ $product['slug'] }}">
    <div @class(['relative min-w-0' => true, 'flex flex-1 items-start gap-3' => $isList])>
        {{-- $productFrame do ProductFrameComposer dựng từ tỉ lệ ảnh sản phẩm của cửa hàng. --}}
        <div @class(['vani-product-card-media relative overflow-hidden bg-subtle' => true, 'aspect-[3/4]' => ! $isList, 'w-20 shrink-0 sm:w-28' => $isList]) @if ($isList) style="aspect-ratio: {{ $productFrame['aspect'] }}" @endif>
            @if ($product['image_url'])
                @include('theme::partials.image', ['src' => $product['image_url'], 'srcset' => $product['image_srcset'] ?? null, 'alt' => '', 'layout' => $layout ?? [null, 4, 2], 'width' => $productFrame['card']['width'], 'height' => $productFrame['card']['height'], 'class' => 'h-full w-full object-cover', 'loading' => $loading ?? 'lazy'])
                @if (! empty($product['hover_image']['url']))
                    @include('theme::partials.image', ['src' => $product['hover_image']['url'], 'srcset' => $product['hover_image']['srcset'] ?? null, 'layout' => $layout ?? [null, 4, 2], 'width' => $productFrame['card']['width'], 'height' => $productFrame['card']['height'], 'class' => 'h-full w-full object-cover', 'hoverOnly' => true])
                @endif
            @endif
            <div @class(['pointer-events-none absolute inset-x-1 top-1 z-10 flex items-start gap-1.5 sm:inset-x-2 sm:top-2', 'flex-col-reverse' => $isList])>
                <div class="hidden min-w-0 max-w-full flex-wrap items-start gap-1.5 has-[>*]:flex">
                    @unless ($product['in_stock'])
                        <x-vani::product-card-label :text="($product['availability_status'] ?? null) === 'not_in_market' ? __('theme::product.not_in_market') : __('theme::product.out_of_stock')" data-vani-stock-label="out-of-stock" />
                    @endunless
                    <x-vani::hook-slot name="vani.storefront.plp.card_badges" :args="[$product]" class="contents" />
                </div>
                <x-vani::hook-slot name="vani.storefront.plp.card_badges.right" :args="[$product]" class="pointer-events-auto ms-auto flex max-w-full shrink-0 flex-col items-end gap-1.5" />
            </div>
        </div>
        <div @class(['flex min-w-0 flex-col gap-1 wrap-anywhere' => true, 'pt-3 md:pt-4 [&_h3]:min-h-[1.25lh]' => ! $isList])>
            @if ($product['brand'])
                <p class="vani-overline text-muted">{{ $product['brand']['name'] }}</p>
            @endif
            <h3 @class(['text-sm leading-snug font-normal text-foreground sm:text-[15px]', 'mt-[1.28125rem]' => ! $isList && ! $product['brand']])>
                <a class="vani-product-card-link" href="{{ vani_route('storefront.product', $product['slug']) }}"><span class="vani-hover-underline">{{ $product['name'] }}</span></a>
            </h3>
            <p class="text-sm leading-snug tabular-nums">@include('theme::partials.price', ['price' => $product['price'], 'product' => $product])</p>
            @if ($colorCount > 0)
                <p class="text-xs tabular-nums text-muted">{{ trans_choice('theme::product.color_count', $colorCount) }}</p>
            @endif
        </div>
    </div>
    <x-vani::hook-slot name="vani.storefront.plp.card.actions" :args="[$product]" @class(['flex shrink-0 flex-wrap items-start gap-2', 'mt-2' => ! $isList]) />
</article>
