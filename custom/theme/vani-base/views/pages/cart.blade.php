@extends('theme::layouts.app')
@section('bottom_nav', 'cart')

@section('title', __('theme::common.cart'))

@section('content')
    <h1 class="mb-6 text-3xl font-medium tracking-tight">{{ __('theme::common.cart') }}</h1>

    {{-- app.js (0.3.94): sửa số lượng, xoá, chọn dòng, mã giảm giá qua window.vani.cart — thay vùng này, không tải lại trang. --}}
    <div data-vani-cart-page aria-live="polite">
        @include('theme::partials.cart-page')
    </div>
    {{-- Giỏ trống: $cart null → mảng rỗng (hợp đồng slot là array); null làm listener lỗi và plugin bị ngắt tạm. --}}
    <x-vani::hook-slot name="vani.storefront.cart.after" :args="[$cart ?? []]" />
@endsection
