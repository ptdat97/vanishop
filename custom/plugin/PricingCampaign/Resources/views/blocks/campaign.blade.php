{{-- Block Builder "Chiến dịch giá": khung màu, đồng hồ dạng ô, dải sản phẩm. Không có chiến dịch phù hợp thì không hiện gì. --}}
@if ($campaign !== null)
    <section class="vani-panel mb-16 md:mb-24 extras-bleed rounded-none" data-tone="dark" @if ($band_color !== null) style="--panel: {{ $band_color }}" @endif data-block="pricing_campaign" data-vani-campaign="{{ $campaign['id'] }}">
        @if ($campaign['banner_url'])
            @include('theme::partials.image', [
                'src' => $campaign['banner_url'], 'srcset' => $campaign['responsive_image']['desktop']['srcset'] ?? null,
                'mobileSource' => $campaign['responsive_image']['mobile'] ?? null,
                'width' => $campaign['responsive_image']['desktop']['width'] ?? null,
                'height' => $campaign['responsive_image']['desktop']['height'] ?? null,
                'layout' => [1152, 1, 1], 'class' => 'mb-6 aspect-4/5 h-auto w-full rounded-[var(--radius-theme)] object-cover md:aspect-video',
            ])
        @endif
        @include('theme::partials.section-heading', [
            'title' => $title !== '' ? $title : $campaign['label'],
            'links' => [['label' => __('vani-pricing-campaign::texts.storefront.see_all'), 'url' => vani_route('storefront.p.vani-pricing-campaign.index')]],
        ])
        @if ($campaign['show_countdown'])
            <div class="mb-6 flex flex-wrap items-center gap-3">
                <p class="text-sm">{{ $campaign['running'] ? __('vani-pricing-campaign::texts.storefront.ends_in') : __('vani-pricing-campaign::texts.storefront.starts_in') }}</p>
                @include('vani-pricing-campaign::countdown-boxes', ['at' => $campaign['running'] ? $campaign['ends_at'] : $campaign['starts_at']])
            </div>
        @endif
        @if ($campaign['content_html'] !== null)
            <div class="vani-prose mb-6 max-w-none text-muted">{!! $campaign['content_html'] !!}</div>
        @endif
        @if ($campaign['products'] !== [])
            @include('theme::partials.product-rail', ['products' => $campaign['products'], 'label' => $title !== '' ? $title : $campaign['label']])
        @endif
        <script src="{{ $scriptSrc }}" defer data-vani-campaign-script
                data-units="{{ json_encode(['d' => __('vani-pricing-campaign::texts.storefront.day'), 'h' => __('vani-pricing-campaign::texts.storefront.hour'), 'm' => __('vani-pricing-campaign::texts.storefront.minute'), 's' => __('vani-pricing-campaign::texts.storefront.second')]) }}"></script>
    </section>
@endif
