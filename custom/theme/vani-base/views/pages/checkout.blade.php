@extends('theme::layouts.app')

@section('title', __('theme::checkout.checkout'))

@section('chrome', 'checkout')

@section('content')
    {{-- $form (CheckoutForm): values = giá trị từng ô (lần gửi trước hoặc điền sẵn từ tài khoản), saved_addresses, errors = tóm tắt lỗi. --}}
    @php
        $values = $form['values'];

        // Kiểu dùng chung — flat luxury: nét mảnh, góc theo --radius-theme, nhãn in hoa giãn chữ, nhiều khoảng trắng.
        $groupClass = 'vani-checkout-group grid min-w-0 gap-x-4 gap-y-5 sm:grid-cols-2';
        $legendClass = 'vani-checkout-heading mb-6 text-[0.8125rem] font-semibold uppercase tracking-[0.18em] text-slate-900';
    @endphp
    {{--
        Bố cục checkout một trang kiểu Shopify (0.5.173): cột trái là form trên nền trắng, nội dung dồn về phía giữa màn hình;
        cột phải là tóm tắt đơn trên nền nhạt kéo tới mép màn hình, ngăn cách bằng một nét mảnh.
        Điện thoại: tóm tắt thu gọn trong <details> ("Hiện tóm tắt đơn hàng" ở đầu trang, không cần JS), tổng + nút đặt hàng ở
        thanh đáy. <details> đứng trước form trong DOM để Enter trong ô nhập bấm nút đầu tiên ("Áp dụng" — tính lại).
    --}}
    <form action="{{ vani_route('storefront.checkout.store') }}" method="post" class="vani-checkout grid bg-white pb-[calc(1rem+env(safe-area-inset-bottom))] lg:min-h-[calc(100vh-4.5rem)] lg:grid-cols-2 lg:pb-0 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]" data-checkout-form>
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">
        <input type="hidden" name="expected_total" value="{{ $quote['total']['amount'] }}">

        {{-- Cột phải: tóm tắt đơn hàng --}}
        <details class="vani-checkout-aside min-w-0 border-b border-border bg-subtle lg:col-start-2 lg:row-start-1 lg:border-b-0 lg:border-l" data-checkout-summary-panel>
            @include('theme::partials.checkout-summary-toggle')
            <div class="px-5 py-6 sm:px-8 lg:sticky lg:top-0 lg:max-w-[30rem] lg:px-12 lg:py-14">
                <p class="sr-only mb-3 text-sm text-accent" role="status" data-checkout-quote-status
                    data-updating="{{ __('theme::checkout.quote_updating') }}"
                    data-updated="{{ __('theme::checkout.quote_updated') }}"
                    data-failed="{{ __('theme::checkout.quote_failed') }}"></p>
                @include('theme::partials.checkout-summary')
            </div>
        </details>

        {{-- Cột trái: thông tin đặt hàng --}}
        <div class="min-w-0 lg:col-start-1 lg:row-start-1">
            <div class="ml-auto w-full max-w-[36rem] space-y-12 px-5 py-8 sm:px-8 lg:px-12 lg:py-14 xl:pr-16">
                <h1 class="sr-only">{{ __('theme::checkout.checkout') }}</h1>

                @if ($form['errors'] !== [])
                    <div id="checkout-errors" role="alert" tabindex="-1" class="rounded-[var(--radius-theme)] border border-red-200 border-l-2 border-l-red-600 bg-red-50/70 px-5 py-4 text-sm text-red-700 outline-none focus-visible:ring-1 focus-visible:ring-red-600" data-checkout-errors>
                        <p class="text-xs font-semibold uppercase tracking-[0.14em]">{{ __('theme::checkout.order_was_not_placed') }}</p>
                        <ul class="mt-2 list-disc space-y-1 pl-5">
                            @foreach ($form['errors'] as $error)
                                <li>@if ($error['target'])<a href="#{{ $error['target'] }}" class="underline underline-offset-2 hover:no-underline">{{ $error['message'] }}</a>@else{{ $error['message'] }}@endif</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <x-vani::hook-slot name="vani.storefront.checkout.contact_before" :args="[$quote]" />

                {{-- Liên hệ --}}
                <fieldset class="{{ $groupClass }}">
                    <legend class="{{ $legendClass }}">{{ __('theme::checkout.contact') }}</legend>
                    @if (count($form['saved_addresses']) > 1)
                        {{-- app.js hiện ô này và điền các ô theo địa chỉ chọn; form đã điền sẵn địa chỉ mặc định. --}}
                        <div hidden class="sm:col-span-2" data-checkout-saved-address-wrap>
                            <x-theme::field for="checkout-saved-address" :label="__('theme::checkout.saved_address')" variant="checkout">
                                <x-theme::select id="checkout-saved-address" data-checkout-saved-address>
                                    <option value="">{{ __('theme::checkout.choose_saved_address') }}</option>
                                    @foreach ($form['saved_addresses'] as $address)
                                        <option value="{{ $address['id'] }}" data-fields="{{ json_encode($address['fields'], JSON_UNESCAPED_UNICODE) }}">{{ $address['label'] }}</option>
                                    @endforeach
                                </x-theme::select>
                            </x-theme::field>
                        </div>
                    @endif
                    @foreach ([
                        ['contact.full_name', 'contact[full_name]', __('theme::common.full_name'), 'text', 'name', 'text', ''],
                        ['contact.phone', 'contact[phone]', __('theme::common.phone_number'), 'tel', 'tel', 'tel', ''],
                        ['contact.email', 'contact[email]', __('theme::checkout.email_optional'), 'email', 'email', 'email', 'sm:col-span-2'],
                    ] as [$key, $name, $label, $type, $autocomplete, $inputmode, $span])
                        <x-theme::field :for="$key" :label="$label" variant="checkout" @class(['min-w-0', $span])>
                            <x-theme::input :id="$key" :name="$name" :type="$type" :autocomplete="$autocomplete" :inputmode="$inputmode" :value="$values[$key] ?? ''" />
                        </x-theme::field>
                    @endforeach
                    <label class="flex cursor-pointer items-start gap-3 text-sm leading-relaxed text-slate-600 sm:col-span-2" data-checkout-marketing>
                        <input type="checkbox" name="marketing_email" value="1" @checked(! empty($values['marketing_email'])) class="mt-1 size-4 shrink-0 rounded-none accent-slate-900">
                        <span>{{ __('theme::checkout.marketing_email') }}</span>
                    </label>
                </fieldset>
                <x-vani::hook-slot name="vani.storefront.checkout.contact_after" :args="[$quote]" />

                {{-- Địa chỉ giao hàng --}}
                <fieldset class="{{ $groupClass }}">
                    <legend class="{{ $legendClass }}">{{ __('theme::common.delivery_address') }}</legend>
                    @if ($provinces !== null)
                        <x-theme::field for="province_code" error="shipping_address.province_code" :label="__('theme::common.province_city')" variant="checkout" class="min-w-0">
                            <x-theme::select id="province_code" name="shipping_address[province_code]" autocomplete="address-level1" data-province-select data-wards-url="{{ url('/api/storefront/v1/address/provinces') }}">
                                <option value="">{{ __('theme::common.select_province') }}</option>
                                @foreach ($provinces as $province)
                                    <option value="{{ $province['code'] }}" @selected(($values['shipping_address.province_code'] ?? '') === $province['code'])>{{ $province['name'] }}</option>
                                @endforeach
                            </x-theme::select>
                        </x-theme::field>
                        <x-theme::field for="ward_code" error="shipping_address.ward_code" :label="__('theme::common.ward')" variant="checkout" class="min-w-0">
                            {{-- Lọc danh sách phường/xã gõ không dấu (app.js hiện ô khi danh sách dài). --}}
                            <input type="search" hidden placeholder="{{ __('theme::common.search_ward_hint') }}" aria-label="{{ __('theme::common.search_ward') }}" aria-controls="ward_code" autocomplete="off" class="vani-checkout-input mt-2" data-ward-filter>
                            <x-theme::select id="ward_code" name="shipping_address[ward_code]" autocomplete="address-level2" data-ward-select>
                                <option value="">{{ $wards === [] ? __('theme::common.select_province_first') : __('theme::common.select_ward') }}</option>
                                @foreach ($wards as $ward)
                                    <option value="{{ $ward['code'] }}" @selected(($values['shipping_address.ward_code'] ?? '') === $ward['code'])>{{ $ward['name'] }}</option>
                                @endforeach
                            </x-theme::select>
                            <button type="button" hidden data-ward-retry class="vani-text-link mt-2 text-xs uppercase tracking-[0.14em]">{{ __('theme::checkout.retry_wards') }}</button>
                        </x-theme::field>
                        <x-theme::field for="shipping_address.street_line" :label="__('theme::common.street_address')" variant="checkout" class="min-w-0 sm:col-span-2">
                            <x-theme::input id="shipping_address.street_line" name="shipping_address[street_line]" autocomplete="address-line1" :value="$values['shipping_address.street_line'] ?? ''" />
                        </x-theme::field>
                    @else
                        @foreach ([
                            ['shipping_address.province_name', 'shipping_address[province_name]', __('theme::common.province_city'), 'address-level1', ''],
                            ['shipping_address.ward_name', 'shipping_address[ward_name]', __('theme::common.ward'), 'address-level2', ''],
                            ['shipping_address.street_line', 'shipping_address[street_line]', __('theme::common.street_address'), 'address-line1', 'sm:col-span-2'],
                        ] as [$key, $name, $label, $autocomplete, $span])
                            <x-theme::field :for="$key" :label="$label" variant="checkout" @class(['min-w-0', $span])>
                                <x-theme::input :id="$key" :name="$name" :autocomplete="$autocomplete" :value="$values[$key] ?? ''" />
                            </x-theme::field>
                        @endforeach
                    @endif
                </fieldset>
                <x-vani::hook-slot name="vani.storefront.checkout.address_after" :args="[$quote]" />
                @include('theme::partials.checkout-extra-fields')

                @include('theme::partials.checkout-shipping')
                <x-vani::hook-slot name="vani.storefront.checkout.after_shipping" :args="[$quote]" />

                @include('theme::partials.checkout-payment')
                <x-vani::hook-slot name="vani.storefront.checkout.payment_after" :args="[$quote]" />

                {{-- Ghi chú --}}
                <x-theme::field for="note" :label="__('theme::checkout.note')" variant="checkout">
                    <x-theme::textarea id="note" name="note" rows="2" class="resize-y">{{ $values['note'] ?? '' }}</x-theme::textarea>
                </x-theme::field>

                {{-- Desktop: quay lại giỏ + đặt hàng (điện thoại dùng thanh đáy) --}}
                <div class="hidden flex-col-reverse items-center gap-5 border-t border-border pt-8 lg:flex lg:flex-row lg:justify-between">
                    <a href="{{ vani_route('storefront.cart') }}" class="vani-text-link inline-flex items-center gap-1.5 text-xs uppercase tracking-[0.14em] no-underline hover:underline">
                        <i data-lucide="chevron-left" class="size-4" aria-hidden="true"></i>{{ __('theme::checkout.return_to_cart') }}
                    </a>
                    <x-theme::button type="submit" variant="primary" size="lg" class="min-w-56" data-checkout-submit>{{ __('theme::checkout.place_order') }}</x-theme::button>
                </div>
            </div>
        </div>

        {{-- Điện thoại: tổng + nút đặt hàng luôn thấy ở đáy màn hình (nút cuối form chỉ hiện từ lg). Đặt cuối form để Enter trong ô
             nhập vẫn bấm nút đầu tiên ("Áp dụng" — tính lại), không đặt hàng ngoài ý muốn. --}}
        @include('theme::partials.checkout-bar')
    </form>
@endsection