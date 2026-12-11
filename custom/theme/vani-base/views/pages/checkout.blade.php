@extends('theme::layouts.app')

@section('title', __('theme::checkout.checkout'))

@section('chrome', 'checkout')

@section('content')
    {{-- $form (CheckoutForm): values = giá trị từng ô (lần gửi trước hoặc điền sẵn từ tài khoản), saved_addresses, errors = tóm tắt lỗi. --}}
    @php($values = $form['values'])
    {{--
        Bố cục kiểu checkout một trang (0.5.173): trái là form trên nền trắng, phải là tóm tắt đơn trên nền nhạt kéo tới mép
        màn hình. Điện thoại: tóm tắt thu gọn trong <details> ("Hiện tóm tắt đơn hàng" ở đầu trang, không cần JS), tổng + nút đặt hàng ở
        thanh đáy.
    --}}
    <form action="{{ vani_route('storefront.checkout.store') }}" method="post" class="vani-checkout grid pb-[calc(7rem+env(safe-area-inset-bottom))] lg:min-h-[calc(100vh-4.5rem)] lg:grid-cols-2 lg:pb-0" data-checkout-form>
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">
        <input type="hidden" name="expected_total" value="{{ $quote['total']['amount'] }}">

        <details class="vani-checkout-aside min-w-0 border-b border-border bg-subtle lg:col-start-2 lg:row-start-1 lg:border-b-0 lg:border-l" data-checkout-summary-panel>
            @include('theme::partials.checkout-summary-toggle')
            <div class="px-4 py-6 lg:sticky lg:top-0 lg:max-w-[30rem] lg:px-10 lg:py-12">
                <p class="sr-only mb-3 text-sm text-accent" role="status" data-checkout-quote-status
                    data-updating="{{ __('theme::checkout.quote_updating') }}"
                    data-updated="{{ __('theme::checkout.quote_updated') }}"
                    data-failed="{{ __('theme::checkout.quote_failed') }}"></p>
                @include('theme::partials.checkout-summary')
            </div>
        </details>

        <div class="min-w-0 lg:col-start-1 lg:row-start-1">
        <div class="ml-auto w-full max-w-[36rem] space-y-8 px-4 py-6 lg:px-10 lg:py-12">
            <h1 class="sr-only">{{ __('theme::checkout.checkout') }}</h1>
            @if ($form['errors'] !== [])
                <div id="checkout-errors" role="alert" tabindex="-1" class="rounded-[var(--radius-theme)] border border-red-200 bg-red-50 p-4 text-sm text-red-700" data-checkout-errors>
                    <p class="font-semibold">{{ __('theme::checkout.order_was_not_placed') }}</p>
                    <ul class="mt-1 list-disc space-y-1 pl-5">
                        @foreach ($form['errors'] as $error)
                            <li>@if ($error['target'])<a href="#{{ $error['target'] }}" class="underline">{{ $error['message'] }}</a>@else{{ $error['message'] }}@endif</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <x-vani::hook-slot name="vani.storefront.checkout.contact_before" :args="[$quote]" />
            <fieldset class="vani-checkout-group space-y-3">
                <legend class="vani-checkout-heading">{{ __('theme::checkout.contact') }}</legend>
                @if (count($form['saved_addresses']) > 1)
                    {{-- app.js hiện ô này và điền các ô theo địa chỉ chọn; form đã điền sẵn địa chỉ mặc định. --}}
                    <div hidden data-checkout-saved-address-wrap>
                        <label for="checkout-saved-address" class="vani-overline text-slate-600">{{ __('theme::checkout.saved_address') }}</label>
                        <select id="checkout-saved-address" class="vani-checkout-input mt-1" data-checkout-saved-address>
                            <option value="">{{ __('theme::checkout.choose_saved_address') }}</option>
                            @foreach ($form['saved_addresses'] as $address)
                                <option value="{{ $address['id'] }}" data-fields="{{ json_encode($address['fields'], JSON_UNESCAPED_UNICODE) }}">{{ $address['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                @foreach ([['contact.full_name', 'contact[full_name]', __('theme::common.full_name'), 'text', 'name', 'text'], ['contact.phone', 'contact[phone]', __('theme::common.phone_number'), 'tel', 'tel', 'tel'], ['contact.email', 'contact[email]', __('theme::checkout.email_optional'), 'email', 'email', 'email']] as [$key, $name, $label, $type, $autocomplete, $inputmode])
                    <div>
                        <label for="{{ $key }}" class="vani-overline text-slate-600">{{ $label }}</label>
                        <input id="{{ $key }}" name="{{ $name }}" type="{{ $type }}" autocomplete="{{ $autocomplete }}" inputmode="{{ $inputmode }}" value="{{ $values[$key] ?? '' }}" @error($key) aria-invalid="true" aria-describedby="{{ $key }}-error" @enderror class="vani-checkout-input mt-1">
                        @error($key)<p id="{{ $key }}-error" class="text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <label class="flex items-start gap-2 text-sm" data-checkout-marketing>
                    <input type="checkbox" name="marketing_email" value="1" @checked(! empty($values['marketing_email'])) class="mt-0.5">
                    <span>{{ __('theme::checkout.marketing_email') }}</span>
                </label>
            </fieldset>
            <x-vani::hook-slot name="vani.storefront.checkout.contact_after" :args="[$quote]" />

            <fieldset class="vani-checkout-group space-y-3">
                <legend class="vani-checkout-heading">{{ __('theme::common.delivery_address') }}</legend>
                @if ($provinces !== null)
                    <div>
                        <label for="province_code" class="vani-overline text-slate-600">{{ __('theme::common.province_city') }}</label>
                        <select id="province_code" name="shipping_address[province_code]" autocomplete="address-level1" @error('shipping_address.province_code') aria-invalid="true" aria-describedby="province_code-error" @enderror data-province-select data-wards-url="{{ url('/api/storefront/v1/address/provinces') }}" class="vani-checkout-input mt-1">
                            <option value="">{{ __('theme::common.select_province') }}</option>
                            @foreach ($provinces as $province)
                                <option value="{{ $province['code'] }}" @selected(($values['shipping_address.province_code'] ?? '') === $province['code'])>{{ $province['name'] }}</option>
                            @endforeach
                        </select>
                        @error('shipping_address.province_code')<p id="province_code-error" class="text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="ward_code" class="vani-overline text-slate-600">{{ __('theme::common.ward') }}</label>
                        {{-- Lọc danh sách phường/xã gõ không dấu (app.js hiện ô khi danh sách dài). --}}
                        <input type="search" hidden placeholder="{{ __('theme::common.search_ward_hint') }}" aria-label="{{ __('theme::common.search_ward') }}" aria-controls="ward_code" autocomplete="off" class="vani-checkout-input mt-1" data-ward-filter>
                        <select id="ward_code" name="shipping_address[ward_code]" autocomplete="address-level2" @error('shipping_address.ward_code') aria-invalid="true" aria-describedby="ward_code-error" @enderror data-ward-select class="vani-checkout-input mt-1">
                            <option value="">{{ $wards === [] ? __('theme::common.select_province_first') : __('theme::common.select_ward') }}</option>
                            @foreach ($wards as $ward)
                                <option value="{{ $ward['code'] }}" @selected(($values['shipping_address.ward_code'] ?? '') === $ward['code'])>{{ $ward['name'] }}</option>
                            @endforeach
                        </select>
                        <button type="button" hidden data-ward-retry class="vani-text-link">{{ __('theme::checkout.retry_wards') }}</button>
                        @error('shipping_address.ward_code')<p id="ward_code-error" class="text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="shipping_address.street_line" class="vani-overline text-slate-600">{{ __('theme::common.street_address') }}</label>
                        <input id="shipping_address.street_line" name="shipping_address[street_line]" type="text" autocomplete="address-line1" value="{{ $values['shipping_address.street_line'] ?? '' }}" @error('shipping_address.street_line') aria-invalid="true" aria-describedby="shipping_address.street_line-error" @enderror class="vani-checkout-input mt-1">
                        @error('shipping_address.street_line')<p id="shipping_address.street_line-error" class="text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                @else
                    @foreach ([['shipping_address.province_name', 'shipping_address[province_name]', __('theme::common.province_city')], ['shipping_address.ward_name', 'shipping_address[ward_name]', __('theme::common.ward')], ['shipping_address.street_line', 'shipping_address[street_line]', __('theme::common.street_address')]] as [$key, $name, $label])
                        <div>
                            <label for="{{ $key }}" class="vani-overline text-slate-600">{{ $label }}</label>
                            <input id="{{ $key }}" name="{{ $name }}" type="text" value="{{ $values[$key] ?? '' }}" @error($key) aria-invalid="true" aria-describedby="{{ $key }}-error" @enderror class="vani-checkout-input mt-1">
                            @error($key)<p id="{{ $key }}-error" class="text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                @endif
            </fieldset>
            <x-vani::hook-slot name="vani.storefront.checkout.address_after" :args="[$quote]" />
            @include('theme::partials.checkout-extra-fields')

            @include('theme::partials.checkout-shipping')
            <x-vani::hook-slot name="vani.storefront.checkout.after_shipping" :args="[$quote]" />

            @include('theme::partials.checkout-payment')
            <x-vani::hook-slot name="vani.storefront.checkout.payment_after" :args="[$quote]" />

            <div>
                <label for="note" class="vani-overline text-slate-600">{{ __('theme::checkout.note') }}</label>
                <textarea id="note" name="note" rows="2" class="vani-checkout-input mt-1">{{ $values['note'] ?? '' }}</textarea>
            </div>

            <div class="hidden flex-col-reverse items-center gap-4 border-t border-border pt-6 lg:flex lg:flex-row lg:justify-between">
                <a href="{{ vani_route('storefront.cart') }}" class="vani-text-link no-underline hover:underline">
                    <i data-lucide="chevron-left" class="size-4" aria-hidden="true"></i>{{ __('theme::checkout.return_to_cart') }}
                </a>
                <button type="submit" class="vani-button-primary min-w-48 rounded-md text-base" data-checkout-submit>{{ __('theme::checkout.place_order') }}</button>
            </div>
        </div>
        </div>

        {{-- Điện thoại: tổng + nút đặt hàng luôn thấy ở đáy màn hình (nút cuối form chỉ hiện từ lg). Đặt cuối form để Enter trong ô
             nhập vẫn bấm nút đầu tiên ("Áp dụng" — tính lại), không đặt hàng ngoài ý muốn. --}}
        @include('theme::partials.checkout-bar')
    </form>
@endsection
