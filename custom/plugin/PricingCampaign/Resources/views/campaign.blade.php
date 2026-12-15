{{-- Một chiến dịch (trang Ưu đãi, block Builder): banner, nhãn, đếm ngược, nội dung, lưới sản phẩm của theme. --}}
<section class="mb-12 space-y-4" data-vani-campaign="{{ $campaign['id'] }}">
    @if ($campaign['banner_url'])
        @include('theme::partials.image', [
            'src' => $campaign['banner_url'], 'srcset' => $campaign['responsive_image']['desktop']['srcset'] ?? null,
            'mobileSource' => $campaign['responsive_image']['mobile'] ?? null,
            'width' => $campaign['responsive_image']['desktop']['width'] ?? null,
            'height' => $campaign['responsive_image']['desktop']['height'] ?? null,
            'layout' => [1152, 1, 1], 'class' => 'aspect-4/5 h-auto w-full rounded-[var(--radius-theme)] object-cover md:aspect-video',
        ])
    @endif
    <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-border pb-3">
        <h2 class="vani-section-title" @if ($campaign['accent_color']) style="color: {{ $campaign['accent_color'] }}" @endif>{{ $title ?? $campaign['label'] }}</h2>
        @if ($campaign['show_countdown'])
            <p class="text-xs tabular-nums text-muted">
                {{ $campaign['running'] ? __('vani-pricing-campaign::texts.storefront.ends_in') : __('vani-pricing-campaign::texts.storefront.starts_in') }}
                @include('vani-pricing-campaign::countdown', ['at' => $campaign['running'] ? $campaign['ends_at'] : $campaign['starts_at']])
            </p>
        @endif
    </div>
    @if ($campaign['content_html'] !== null)
        <div class="vani-prose max-w-none text-muted">{!! $campaign['content_html'] !!}</div>
    @endif
    @if ($campaign['products'] !== [])
        @include('theme::partials.product-grid', ['products' => $campaign['products']])
    @endif
</section>
