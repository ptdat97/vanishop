@extends('theme::layouts.app')

@section('title', __('vani-wishlist::storefront.wishlist_products'))

@section('content')
    <x-theme::account-layout>
        <x-theme::page-title :title="__('vani-wishlist::storefront.wishlist_products')" />
        @include('vani-wishlist::items')
    </x-theme::account-layout>
@endsection
