{{-- Điểm dự kiến dưới giá (spec §7.2): theo hạng thấp nhất vì trang cache chung cho mọi khách. $points --}}
<p class="mt-2 text-xs tabular-nums text-olive" data-vani-loyalty-estimate>{{ __('vani-loyalty::storefront.pdp_estimate', ['points' => number_format($points, 0, ',', '.')]) }}</p>
