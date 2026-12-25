{{-- Một món đã nhận: thông tin, đánh giá đã viết, biểu mẫu viết hoặc sửa. $token null = trang trong tài khoản. --}}
<li class="py-6" data-review-item>
    <div class="flex items-start gap-4 text-sm">
        @if (! empty($item['product']['image_url']))
            <img src="{{ $item['product']['image_url'] }}" alt="" width="64" height="96" loading="lazy" class="aspect-[2/3] w-16 shrink-0 object-cover">
        @endif
        <div class="min-w-0 flex-1">
            @if ($item['product'])
                <a class="font-medium text-primary underline-offset-4 hover:underline" href="{{ vani_route('storefront.product', $item['product']['slug']) }}">{{ $item['product_name'] }}</a>
            @else
                <span class="font-medium">{{ $item['product_name'] }}</span>
            @endif
            @if ($item['variant_label'])
                <p class="text-muted">{{ $item['variant_label'] }}</p>
            @endif
            <p class="mt-1 text-xs text-muted">{{ __('vani-product-reviews::storefront.order_delivered', ['number' => $item['order_number'], 'date' => vani_date($item['delivered_at'])]) }}</p>
            @if ($item['review'])
                <div class="mt-3" data-review-current>
                    <p>@include('vani-product-reviews::stars', ['value' => $item['review']['rating']]) <span class="sr-only">{{ __('vani-product-reviews::storefront.stars', ['count' => $item['review']['rating']]) }}</span>
                        <span class="text-xs text-muted">{{ __('vani-product-reviews::storefront.status.'.$item['review']['status']) }}</span></p>
                    <p class="mt-1 whitespace-pre-line">{{ $item['review']['body'] }}</p>
                    @if ($item['review']['reply'])
                        <p class="mt-2 whitespace-pre-line bg-subtle p-3"><strong class="font-medium">{{ __('vani-product-reviews::storefront.store_reply') }}:</strong> {{ $item['review']['reply']['body'] }}</p>
                    @endif
                </div>
            @endif
        </div>
    </div>
    @if ($item['can_review'] || ($item['review']['can_edit'] ?? false))
        <details class="mt-4" @if ($open) open @endif>
            <summary class="vani-summary min-h-11 text-sm font-medium">{{ $item['review'] ? __('vani-product-reviews::storefront.edit') : __('vani-product-reviews::storefront.write') }}</summary>
            <form class="max-w-lg space-y-4 pt-3" data-vani-review-form="{{ $item['review'] ? $storeUrl.'/'.$item['review']['id'] : $storeUrl }}"
                  data-done="{{ __('vani-product-reviews::storefront.submitted.pending') }}" data-done-published="{{ __('vani-product-reviews::storefront.submitted.published') }}"
                  data-rating-required="{{ __('vani-product-reviews::storefront.rating_required') }}">
                @if ($item['review'])
                    <input type="hidden" name="_method" value="PATCH">
                @else
                    <input type="hidden" name="purchase_id" value="{{ $item['purchase_id'] }}">
                @endif
                @if ($token)
                    <input type="hidden" name="token" value="{{ $token }}">
                @endif
                <fieldset>
                    <legend class="vani-field-label">{{ __('vani-product-reviews::storefront.rating') }} <span aria-hidden="true">*</span></legend>
                    <div class="flex" data-review-stars>
                        @foreach ([1, 2, 3, 4, 5] as $star)
                            <label class="flex size-11 cursor-pointer items-center justify-center text-border has-focus-visible:outline-2">
                                <input class="sr-only" type="radio" name="rating" value="{{ $star }}" @checked(($item['review']['rating'] ?? null) === $star)>
                                <x-theme::icon name="star" class="size-6 fill-current" /><span class="sr-only">{{ __('vani-product-reviews::storefront.stars', ['count' => $star]) }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <x-theme::field for="review-title-{{ $item['purchase_id'] }}" :label="__('vani-product-reviews::storefront.review_title')">
                    <x-theme::input id="review-title-{{ $item['purchase_id'] }}" name="title" maxlength="120" :value="$item['review']['title'] ?? ''" />
                </x-theme::field>
                <x-theme::field for="review-body-{{ $item['purchase_id'] }}" :label="__('vani-product-reviews::storefront.body')" :hint="__('vani-product-reviews::storefront.body_length')" required>
                    <x-theme::textarea id="review-body-{{ $item['purchase_id'] }}" name="body" rows="4" minlength="10" maxlength="2000" required>{{ $item['review']['body'] ?? '' }}</x-theme::textarea>
                </x-theme::field>
                @if ($asksFit)
                    <x-theme::field for="review-fit-{{ $item['purchase_id'] }}" :label="__('vani-product-reviews::storefront.fit_question')">
                        <x-theme::select id="review-fit-{{ $item['purchase_id'] }}" name="fit">
                            <option value="">{{ __('vani-product-reviews::storefront.fit_skip') }}</option>
                            @foreach (['small', 'true', 'large'] as $fit)
                                <option value="{{ $fit }}" @selected(($item['review']['fit'] ?? null) === $fit)>{{ __('vani-product-reviews::storefront.fit.'.$fit) }}</option>
                            @endforeach
                        </x-theme::select>
                    </x-theme::field>
                @endif
                @if ($maxPhotos > 0)
                    @if (! empty($item['review']['photos']))
                        <div class="flex flex-wrap gap-3">
                            @foreach ($item['review']['photos'] as $photo)
                                <div class="text-xs">
                                    <img src="{{ $photo['thumb_url'] }}" alt="{{ __('vani-product-reviews::storefront.photo_alt') }}" width="64" height="64" class="size-16 object-cover">
                                    <x-theme::checkbox name="remove_photos[]" :value="$photo['id']">{{ __('vani-product-reviews::storefront.remove_photo') }}</x-theme::checkbox>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <x-theme::field for="review-photos-{{ $item['purchase_id'] }}" :label="__('vani-product-reviews::storefront.photos')" :hint="__('vani-product-reviews::storefront.photos_hint', ['max' => $maxPhotos])">
                        <x-theme::input id="review-photos-{{ $item['purchase_id'] }}" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple />
                    </x-theme::field>
                @endif
                <input type="hidden" name="anonymous" value="0">
                <x-theme::checkbox name="anonymous" value="1" :checked="$item['review']['anonymous'] ?? false">{{ __('vani-product-reviews::storefront.post_anonymously') }}</x-theme::checkbox>
                <p class="vani-field-error" role="alert" data-review-error hidden></p>
                <x-theme::button type="submit" variant="primary">{{ __('vani-product-reviews::storefront.submit') }}</x-theme::button>
            </form>
        </details>
    @elseif (! $item['review'])
        <p class="mt-2 text-sm text-muted">{{ __('vani-product-reviews::storefront.rejected.review_window_closed') }}</p>
    @endif
    <p class="mt-3 text-sm" role="status" data-review-done></p>
</li>
