@extends('theme::layouts.app')
@section('bottom_nav', 'cart')

@section('title', __('theme::common.cart'))

@section('content')
    <x-theme::page-title :title="__('theme::common.cart')" />

    {{-- app.js (0.3.94): sửa số lượng, xoá, chọn dòng, mã giảm giá qua window.vani.cart — thay vùng này, không tải lại trang. --}}
    <div data-vani-cart-page aria-live="polite">
        @include('theme::partials.cart-page')
    </div>
    {{-- Giỏ trống: $cart null → mảng rỗng (hợp đồng slot là array); null làm listener lỗi và plugin bị ngắt tạm. --}}
    <x-vani::hook-slot name="vani.storefront.cart.after" :args="[$cart ?? []]" />
@endsection
