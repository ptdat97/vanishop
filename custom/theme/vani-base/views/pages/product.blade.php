@extends('theme::layouts.app')

{{-- $page: dữ liệu hiển thị Core dựng sẵn (Storefront\View\ProductPage) — metadata, breadcrumb, gallery, bộ chọn biến thể. --}}
@section('title', $page['meta']['title'])
@if ($page['meta']['description'] !== null)
    @section('description', $page['meta']['description'])
@endif
@if ($page['meta']['image'] !== null)
    @section('og_image', $page['meta']['image'])
@endif
@section('og_type', 'product')

@push('head')
    @foreach ($page['meta']['json_ld'] as $jsonLd)
        <script type="application/ld+json">{!! $jsonLd !!}</script>
    @endforeach
@endpush

@section('content')
    @include('theme::partials.breadcrumb', ['crumbs' => $page['crumbs']])

    {{-- Từ md: cột trái là ảnh rồi slot after_details, cột phải là khối mua và thông tin chi tiết (dính khi cuộn). Điện thoại theo DOM: ảnh → mua → chi tiết → after_details. --}}
    <div class="grid items-start gap-x-9 gap-y-7 md:grid-cols-[minmax(0,4fr)_minmax(0,3fr)] md:grid-rows-[auto_1fr] md:gap-y-10 lg:grid-cols-2 lg:gap-x-16">
        @php($gallery = $page['gallery'])
        @php($picker = $page['variant_state'])
        @php($selected = $picker['selected'])
        <div class="min-w-0">
            <x-vani::hook-slot name="vani.storefront.pdp.before_gallery" :args="[$product]" />
            <div data-product-gallery>
                {{-- Desktop: thumbnail thành cột dọc bên trái (cao bằng ảnh lớn, cuộn dọc); di động: hàng ngang dưới ảnh. DOM giữ ảnh lớn trước. --}}
                <div class="md:flex md:flex-row-reverse md:gap-3">
                <div class="vani-pdp-gallery relative overflow-hidden md:min-w-0 md:flex-1 rounded-[var(--radius-theme)] bg-subtle" style="aspect-ratio: {{ $gallery['aspect'] }}" data-gallery-slider
                     role="region" aria-roledescription="carousel" aria-label="{{ $gallery['label'] }}">
                    <div class="flex h-full snap-x snap-mandatory overflow-x-auto overscroll-x-contain [scrollbar-width:none]" data-gallery-track>
                        @foreach ($gallery['slides'] as $slide)
                            <div class="h-full w-full shrink-0 snap-start" data-gallery-slide @if ($slide['hidden']) hidden @endif>
                                @if ($slide['kind'] === 'video')
                                    <video src="{{ $slide['url'] }}" @if ($slide['poster']) poster="{{ $slide['poster'] }}" @endif controls playsinline muted preload="{{ $slide['main'] ? 'metadata' : 'none' }}"
                                           aria-label="{{ $slide['alt'] }}" class="h-full w-full bg-black object-contain" data-gallery-video></video>
                                @else
                                {{-- PhotoSwipe dùng URL và kích thước ảnh gốc từ ProductPage. --}}
                                <a href="{{ $slide['zoom']['url'] }}" data-pswp-width="{{ $slide['zoom']['width'] }}" data-pswp-height="{{ $slide['zoom']['height'] }}" target="_blank" rel="noopener" class="block h-full cursor-zoom-in"
                                   aria-label="{{ $slide['zoom_label'] }}">
                                    <img {{ $slide['main'] ? 'data-gallery-main' : 'data-gallery-image' }} src="{{ $slide['url'] }}" alt="{{ $slide['alt'] }}" width="{{ $slide['width'] }}" height="{{ $slide['height'] }}"
                                         @if ($slide['srcset']) srcset="{{ $slide['srcset'] }}" sizes="(min-width: 1024px) 42vw, (min-width: 768px) 57vw, 100vw" @endif
                                         @if ($slide['main']) fetchpriority="high" @else loading="lazy" @endif decoding="async" class="h-full w-full object-contain md:object-cover">
                                </a>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if ($gallery['placeholder'] ?? null)
                        <img data-gallery-placeholder src="{{ $gallery['placeholder'] }}" alt="" class="pointer-events-none absolute inset-0 h-full w-full object-cover" @if ($gallery['visible_count'] > 0) loading="lazy" hidden @endif>
                    @endif
                    @if ($gallery['navigation'])
                        <button type="button" class="vani-carousel-nav left-2 min-h-11 min-w-11" data-gallery-previous data-js-only @if ($gallery['visible_count'] < 2) hidden @else disabled @endif aria-label="{{ __('theme::common.previous_image') }}"><x-theme::icon name="chevron-left" /></button>
                        <button type="button" class="vani-carousel-nav right-2 min-h-11 min-w-11" data-gallery-next data-js-only @if ($gallery['visible_count'] < 2) hidden @endif aria-label="{{ __('theme::common.next_image') }}"><x-theme::icon name="chevron-right" /></button>
                        <span class="pointer-events-none absolute right-2 bottom-2 rounded-[var(--radius-full)] bg-surface/95 px-2.5 py-1 text-[11px] tabular-nums text-foreground" data-js-only data-gallery-counter @if ($gallery['visible_count'] < 2) hidden @endif>
                            <span data-gallery-position>1</span> / <span data-gallery-total>{{ $gallery['visible_count'] }}</span>
                        </span>
                    @endif
                </div>
                @if ($gallery['thumbs'] !== [])
                    <div class="relative md:w-20 md:shrink-0" data-gallery-thumbs @if ($gallery['visible_count'] < 2) hidden @endif>
                    <div class="mt-3 flex gap-3 overflow-x-auto pb-1 md:absolute md:inset-0 md:mt-0 md:flex-col md:overflow-x-hidden md:overflow-y-auto md:pb-0 md:[scrollbar-width:thin]">
                        @foreach ($gallery['thumbs'] as $thumb)
                            <button type="button" data-gallery-thumb data-index="{{ $thumb['index'] }}" @if ($thumb['hidden']) hidden @endif @class(['min-h-11 w-18 shrink-0 overflow-hidden rounded-[var(--radius-theme)] border transition-colors md:w-full', 'border-primary' => $thumb['active'], 'border-border hover:border-muted' => ! $thumb['active']]) style="aspect-ratio: {{ $gallery['aspect'] }}" aria-label="{{ $thumb['label'] }}" @if ($thumb['active']) aria-current="true" @endif>
                                @if ($thumb['thumb_url'])
                                    <img src="{{ $thumb['thumb_url'] }}" alt="" loading="lazy" decoding="async" width="{{ $thumb['width'] }}" height="{{ $thumb['height'] }}" class="h-full w-full object-cover">
                                @else
                                    <span class="flex h-full w-full items-center justify-center bg-black text-white"><x-theme::icon name="play" class="size-5 fill-current" /></span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                    </div>
                @endif
                </div>
                <x-vani::hook-slot name="vani.storefront.pdp.gallery_after" :args="[$product]" />
            </div>
        </div>

        <div class="min-w-0 break-words md:sticky md:top-24 md:col-start-2 md:row-span-2 md:row-start-1 xl:max-w-[34rem]" data-vani-product-details>
            @if ($product['brand'])
                <a href="{{ vani_route('storefront.brand', $product['brand']['slug']) }}" class="vani-text-link vani-overline text-muted">{{ $product['brand']['name'] }}</a>
            @endif
            <div class="mt-2 mb-3 hidden flex-wrap items-start gap-1.5 has-[>*]:flex">
                @unless ($product['in_stock'])
                    <x-vani::product-card-label :text="($product['inventory']['availability_status'] ?? null) === 'not_in_market' ? __('theme::product.not_in_market') : __('theme::product.out_of_stock')" data-vani-stock-label="out-of-stock" />
                @endunless
                <x-vani::hook-slot name="vani.storefront.pdp.badges" :args="[$product]" class="contents flex-row" />
            </div>
            <h1 class="vani-product-title mt-1">{{ $product['name'] }}</h1>
            <x-vani::hook-slot name="vani.storefront.pdp.after_title" :args="[$product]" />

            <p class="mt-3 text-2xl tabular-nums" aria-live="polite" aria-atomic="true" data-product-price data-vani-value="in_stock" data-vani-code="{{ $product['in_stock'] ? '1' : '0' }}">@if ($selected['price_html'] ?? null){!! $selected['price_html'] !!}@else @include('theme::partials.price', ['price' => $product['price'], 'product' => $product]) @endif</p>
            @if ($picker['options'] !== [] && ($selected['price_html'] ?? null))
                <template data-variant-range-price>@include('theme::partials.price', ['price' => $product['price'], 'product' => $product])</template>
            @endif
            {{-- Giá thành viên (Phase 8): trang cache được hiện giá chung; JS điền giá theo nhóm của khách đăng nhập. --}}
            <p class="mt-1 text-lg font-medium tabular-nums text-muted" data-vani-member-price data-route="{{ route('api.storefront.v1.me.prices') }}" hidden></p>
            <x-vani::hook-slot name="vani.storefront.pdp.after_price" :args="[$product]" />
            <x-vani::hook-slot name="vani.storefront.pdp.before_add_to_cart" :args="[$product]" />

            @include('theme::partials.set-contents', ['variants' => $product['variants'], 'selected' => $selected, 'choosable' => $picker['options'] !== []])

            {{-- Không @csrf/old() để HTML như nhau ở cả chế độ cache CDN (không phiên); POST /gio-hang miễn CSRF (cookie phiên SameSite=Lax). --}}
            <form id="vani-purchase" tabindex="-1" action="{{ vani_route('storefront.cart.add') }}" method="post" class="mt-5 scroll-mt-24 space-y-5 border-t border-border pt-5" data-variant-form>
                @if ($picker['options'] !== [])
                    @include('theme::partials.variant-picker', ['picker' => $picker, 'productSlug' => $product['slug'], 'canBuy' => $page['can_buy']])
                @elseif ($selected !== null)
                    <input type="hidden" name="variant_id" value="{{ $selected['id'] }}" @disabled(! $selected['purchasable'])>
                @endif
                {{-- Ngay dưới bộ chọn: bảng size, báo sắp hết hàng… nằm cạnh lựa chọn mà nó giải thích. --}}
                <x-vani::hook-slot name="vani.storefront.pdp.add_to_cart_fields" :args="[$product]" />
                {{-- Không CDN: lỗi của lần gửi trước render sẵn; trang cache CDN: JS điền từ /_vani/phien. --}}
                <p id="vani-variant-error" role="alert" class="text-xs text-danger" data-vani-error-for="variant_id" @unless ($errors->has('variant_id')) hidden @endunless>{{ $errors->first('variant_id') }}</p>

                <div class="grid gap-2.5">
                    <div class="flex items-center gap-2.5">
                        <x-theme::quantity id="quantity" name="quantity" :label="__('theme::common.quantity')" :min="$product['purchase']['min_quantity']" :max="$product['purchase']['max_quantity']" :value="$product['purchase']['min_quantity']" />
                        <x-theme::button type="submit" variant="primary" class="min-w-0 flex-1" data-pdp-purchase :disabled="! $page['purchase_enabled']">
                            {{ $page['purchase_enabled'] ? __('theme::product.add_to_cart') : ($page['not_in_market'] ? __('theme::product.not_in_market') : __('theme::product.out_of_stock')) }}
                        </x-theme::button>
                    </div>
                    {{-- Mua ngay (§3.8): thêm rồi chỉ thanh toán riêng món này; món khác vẫn ở lại giỏ. --}}
                    @if ($product['in_stock'])
                        <x-theme::button type="submit" variant="secondary" block name="buy_now" value="1" data-pdp-buy-now :disabled="! $page['purchase_enabled']">{{ __('theme::product.buy_now') }}</x-theme::button>
                    @endif
                </div>
            </form>
            @if ($page['can_buy'])
                {{-- Thanh mua nhanh (điện thoại): tên và giá luôn thấy được; giá do product.js lấy từ giá đang hiện của trang. --}}
                <div class="vani-pdp-shortcut md:hidden" data-pdp-shortcut hidden>
                    <div class="min-w-0">
                        <p class="truncate text-xs text-muted">{{ $product['name'] }}</p>
                        <p class="text-base font-medium tabular-nums text-primary" data-pdp-shortcut-price hidden></p>
                    </div>
                    <x-theme::button href="#vani-purchase" variant="primary">{{ __('theme::product.shop_product') }}</x-theme::button>
                </div>
            @endif
            <x-vani::hook-slot name="vani.storefront.pdp.after_add_to_cart" :args="[$product]" />

            <div class="mt-6 hidden has-[>*]:block" data-vani-product-info>
                @if ($page['description_html'] !== '')
                    <details class="border-b border-border py-2 first:border-t">
                        <summary class="vani-summary min-h-11"><h2 class="vani-panel-title text-primary">{{ __('theme::product.description') }}</h2><svg class="size-4 shrink-0 text-muted transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg></summary>
                        <div class="vani-prose pb-4 text-sm">{!! $page['description_html'] !!}</div>
                    </details>
                @endif
                @if ($product['attributes'] !== [] || $product['origin_country'] !== null)
                    <details class="border-b border-border py-2 first:border-t">
                        <summary class="vani-summary min-h-11"><h2 class="vani-panel-title text-primary">{{ __('theme::product.specifications') }}</h2><svg class="size-4 shrink-0 text-muted transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg></summary>
                        <dl class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-x-4 gap-y-2 pb-4 text-sm">
                            @if ($product['origin_country'] !== null)
                                <dt class="text-muted">{{ __('theme::product.origin_country') }}</dt>
                                <dd class="text-foreground" data-vani-product-origin>{{ $product['origin_country']['name'] }}</dd>
                            @endif
                            @foreach ($product['attributes'] as $attribute)
                                @continue($attribute['value_label'] === null)
                                <dt class="text-muted">{{ $attribute['name'] }}</dt>
                                <dd class="text-foreground">{{ $attribute['value_label'] }}</dd>
                            @endforeach
                        </dl>
                    </details>
                @endif
                @if ($page['care_html'] !== '')
                    <details class="border-b border-border py-2 first:border-t">
                        <summary class="vani-summary min-h-11"><h2 class="vani-panel-title text-primary">{{ __('theme::product.care') }}</h2><svg class="size-4 shrink-0 text-muted transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg></summary>
                        <div class="vani-prose pb-4 text-sm text-muted">{!! $page['care_html'] !!}</div>
                    </details>
                @endif
            </div>
        </div>

        <div class="hidden min-w-0 break-words has-[>*]:block md:col-start-1 md:row-start-2 [&>.vani-slot>:first-child]:mt-0">
            <x-vani::hook-slot name="vani.storefront.pdp.after_details" :args="[$product]" />
        </div>
    </div>

    {{-- Video: embed_url do plugin VideoDriver trả về (https), theme tự dựng iframe. --}}
    @if (($product['videos'] ?? []) !== [])
        <section class="mt-14">
            <h2 class="vani-section-title mb-6 border-b border-border pb-4">{{ __('theme::product.videos') }}</h2>
            <div class="grid gap-6 md:grid-cols-2" data-vani-motion-stagger>
                @foreach ($product['videos'] as $video)
                    @if ($video['embed_url'] !== null)
                        <div class="aspect-video overflow-hidden rounded-[var(--radius-theme)] bg-subtle" data-vani-motion-item>
                            <iframe src="{{ $video['embed_url'] }}" title="{{ $video['title'] ?? $product['name'] }}" loading="lazy" class="h-full w-full" allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                        </div>
                    @else
                        <a href="{{ $video['watch_url'] }}" target="_blank" rel="noopener" class="block text-sm underline">{{ $video['title'] ?? $video['watch_url'] }}</a>
                    @endif
                @endforeach
            </div>
        </section>
    @endif
    <x-vani::hook-slot name="vani.storefront.pdp.after_videos" :args="[$product]" />

    @foreach ($product['links'] ?? [] as $link)
        <section class="mt-12">
            @include('theme::partials.section-heading', ['title' => $link['name'] ?? $link['code']])
            @include('theme::partials.product-rail', ['products' => array_slice($link['products'], 0, 8), 'label' => $link['name'] ?? $link['code']])
        </section>
    @endforeach
    <x-vani::hook-slot name="vani.storefront.pdp.after_related_products" :args="[$product]" />
    <span hidden data-vani-product-view="{{ $product['id'] }}" data-url="{{ route('api.storefront.v1.products.views') }}"></span>
@endsection
