@extends('theme::layouts.app')

{{-- $meta (PageMeta): tiêu đề/mô tả/ảnh chia sẻ đã có dự phòng. --}}
@section('title', $meta['title'])
@if ($meta['description'] !== null)
    @section('description', $meta['description'])
@endif
@if ($meta['image'] !== null)
    @section('og_image', $meta['image'])
@endif

{{-- Đầu trang: plugin trả nội dung ở slot plp.header thì thay phần đầu mặc định của theme (tiêu đề + mô tả). --}}
@php($listingContext = ['type' => 'collection', 'collection' => $collection, 'category' => null, 'brand' => null])
@section('content')
    @include('theme::partials.breadcrumb', ['crumbs' => $crumbs])
    <x-vani::hook-slot name="vani.storefront.plp.header" :args="[$listingContext]">
        @include('theme::partials.page-header', ['titleId' => 'listing-title', 'heading' => $collection['name'], 'intro' => $collection['description'] ?? null, 'introHtml' => $collection['description_html'] ?? null])
    </x-vani::hook-slot>
    <div id="listing-products" class="scroll-mt-24">
        @include('theme::partials.listing', ['listingContext' => $listingContext])
    </div>
@endsection
