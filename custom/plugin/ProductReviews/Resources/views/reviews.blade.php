{{--
    Section đánh giá dưới phần mua hàng ở trang sản phẩm: tóm tắt và trang đầu in sẵn (HTML giống nhau với mọi khách, cache CDN được); lọc, sắp xếp,
    xem thêm do product-reviews.js gọi Storefront API.
--}}
<section id="vani-reviews" class="mt-14 scroll-mt-24" data-vani-reviews="{{ $listUrl }}"
         data-stars="{{ __('vani-product-reviews::storefront.stars', ['count' => '__N__']) }}" data-bought="{{ __('vani-product-reviews::storefront.bought', ['variant' => '__V__']) }}"
         data-photo-alt="{{ __('vani-product-reviews::storefront.photo_alt') }}" aria-labelledby="vani-reviews-title">
    <h2 id="vani-reviews-title" class="vani-section-title mb-6 border-b border-border pb-4">{{ __('vani-product-reviews::storefront.title') }} ({{ vani_number($summary['count']) }})</h2>
    <div class="grid items-start gap-7 md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] lg:gap-16">
        <div>
            <div class="flex items-center gap-4">
                <p class="text-center"><span class="block text-2xl tabular-nums">{{ $average }}</span>@include('vani-product-reviews::stars', ['value' => $summary['average']])</p>
                <ul class="min-w-0 flex-1 text-xs text-muted">
                    @foreach ([5, 4, 3, 2, 1] as $star)
                        <li class="flex items-center gap-2">
                            <span class="flex w-6 shrink-0 items-center gap-1 tabular-nums">{{ $star }}<x-theme::icon name="star" class="size-3 fill-current" /></span>
                            <span class="h-1 flex-1 bg-subtle" aria-hidden="true"><span class="block h-full bg-primary" style="width: {{ round($distribution[$star] / $summary['count'] * 100) }}%"></span></span>
                            <span class="w-6 shrink-0 text-end tabular-nums">{{ vani_number($distribution[$star]) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            @if ($fitPercent !== null)
                <p class="mt-3 text-sm">{{ __('vani-product-reviews::storefront.fit_summary', ['percent' => $fitPercent]) }}</p>
            @endif
        </div>
        <div class="min-w-0">
            <form class="flex flex-wrap items-center gap-4" data-reviews-filter>
                <x-theme::select name="rating" bare class="min-h-11 text-sm" :aria-label="__('vani-product-reviews::storefront.filter_rating')">
                    <option value="">{{ __('vani-product-reviews::storefront.all_ratings') }}</option>
                    @foreach ([5, 4, 3, 2, 1] as $star)
                        <option value="{{ $star }}">{{ __('vani-product-reviews::storefront.stars', ['count' => $star]) }}</option>
                    @endforeach
                </x-theme::select>
                <x-theme::select name="sort" bare class="min-h-11 text-sm" :aria-label="__('vani-product-reviews::storefront.sort_label')">
                    @foreach ($sorts as $sort)
                        <option value="{{ $sort }}">{{ __('vani-product-reviews::storefront.sort.'.$sort) }}</option>
                    @endforeach
                </x-theme::select>
                @if ($summary['photos_count'] > 0)
                    <x-theme::checkbox name="with_photos" value="1">{{ __('vani-product-reviews::storefront.with_photos') }}</x-theme::checkbox>
                @endif
            </form>
            <ul class="mt-4" data-reviews-list>
                @foreach ($reviews as $review)
                    @include('vani-product-reviews::review', ['review' => $review])
                @endforeach
            </ul>
            <template data-reviews-template>@include('vani-product-reviews::review', ['review' => null])</template>
            <p class="text-sm text-muted" role="status" data-reviews-empty="{{ __('vani-product-reviews::storefront.no_match') }}"></p>
            <x-theme::button variant="outline" block class="mt-2" data-reviews-more :hidden="! $hasMore">{{ __('vani-product-reviews::storefront.more') }}</x-theme::button>
        </div>
    </div>
</section>
@if ($scriptSrc !== '')
    <script src="{{ $scriptSrc }}" defer data-vani-product-reviews-script></script>
@endif
