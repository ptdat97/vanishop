{{--
    Bảng size trên trang sản phẩm (vani.size-chart). $chart: SizeCharts::present
    Hiển thị trong slot `vani.storefront.pdp.add_to_cart_fields` (ADR-025).
    Khung dialog dùng chung của theme: `<x-theme::modal>`.
--}}

<div data-vani-size-chart data-suggested="{{ __('vani-size-chart::storefront.suggested_size') }}" data-no-match="{{ __('vani-size-chart::storefront.no_matching_size') }}">
    <button type="button" class="inline-flex min-h-11 items-center text-sm underline md:min-h-0" data-size-chart-open>{{ __('vani-size-chart::storefront.size_chart') }}</button>
    <x-theme::modal id="vani-size-chart-dialog" :title="$chart['name']" class="max-w-2xl" data-size-chart-dialog>
        @include('vani-size-chart::dialog-content', ['chart' => $chart])
    </x-theme::modal>
</div>
@if ($scriptSrc !== '')
    <script src="{{ $scriptSrc }}" defer></script>
@endif
