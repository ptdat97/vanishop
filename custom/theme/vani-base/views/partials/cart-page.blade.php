{{--
    Thân trang giỏ (0.3.94) — trang `pages.cart` và JSON của CartController (`page_html`, khi JS trên trang giỏ gửi
    `X-Vani-Cart-View: page`) dùng chung: app.js thay vùng [data-vani-cart-page] sau mỗi thao tác, không tải lại trang.
    $cart: null | giỏ (CartPresenter::present) · $voucher: null | CartVoucher::preview.

    Bố cục flat luxury: từ lg chia 2 cột — trái là danh sách sản phẩm, phải là tóm tắt + nút thanh toán (dính khi cuộn).
    Dưới lg, cột phải dùng `display: contents` để thanh đáy [data-cart-bottom] vẫn dính theo cả vùng giỏ như trước.
--}}
@if ($cart === null || $cart['lines'] === [])
    <x-theme::empty-state :message="__('theme::cart.cart_empty')" :action-url="vani_route('storefront.home')" :action-label="__('theme::cart.continue_shopping')" class="py-20" />
    <x-vani::hook-slot name="vani.storefront.cart.empty" />
@else
    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_24rem] lg:items-start lg:gap-12 xl:grid-cols-[minmax(0,1fr)_26rem] xl:gap-16">
        {{-- Cột trái: dòng sản phẩm --}}
        <div class="min-w-0">
            @include('theme::partials.notices', ['notices' => $cart['notices']])
            <x-vani::hook-slot name="vani.storefront.cart.before_lines" :args="[$cart]" />
            {{-- Chọn dòng để thanh toán (§3.8): ô chọn thuộc form này qua thuộc tính form=, JS tự gửi khi đổi. --}}
            <form id="cart-selection" action="{{ vani_route('storefront.cart.select') }}" method="post" class="mb-2 flex items-center gap-4">
                @csrf
                <label class="flex min-h-11 cursor-pointer items-center gap-3 text-xs tracking-[0.08em] uppercase text-muted">
                    <input id="cart-select-all" type="checkbox" class="size-4.5 rounded-none accent-primary" data-select-all @checked(collect($cart['lines'])->every(fn ($line) => $line['selected'] || in_array('unavailable', $line['issues'], true)))>
                    {{ __('theme::cart.select_all') }}
                </label>
            </form>
            <ul class="divide-y divide-border border-y border-border">
                @foreach ($cart['lines'] as $line)
                    {{-- Điện thoại: ảnh bên trái; tên, giá, số lượng xếp dọc bên phải. Từ sm: một hàng ngang. --}}
                    <li class="grid grid-cols-[auto_auto_minmax(0,1fr)] items-start gap-x-3 gap-y-2.5 py-5 sm:grid-cols-[auto_auto_minmax(0,1fr)_auto_auto_auto] sm:items-center sm:gap-x-6 sm:py-6">
                        @php($unavailable = in_array('unavailable', $line['issues'], true))
                        <label class="-ms-3.5 -me-2 flex min-h-11 min-w-11 cursor-pointer items-center justify-center self-center max-sm:row-span-3 sm:me-0">
                            <span class="sr-only">{{ __('theme::cart.select_checkout') }} · {{ $line['product']['name'] ?? $line['sku'] }}</span>
                            <input id="cart-select-{{ $line['id'] }}" type="checkbox" name="lines[]" value="{{ $line['id'] }}" form="cart-selection" data-select-line class="size-4.5 rounded-none accent-primary disabled:opacity-40" @checked($line['selected']) @disabled($unavailable)>
                        </label>
                        <div class="w-20 overflow-hidden rounded-theme bg-subtle max-sm:row-span-3 {{ $unavailable ? 'opacity-60' : '' }}" style="aspect-ratio: {{ $productFrame['aspect'] }}" data-cart-line-image>
                            @if ($line['product']['image_url'] ?? null)
                                {{-- Link trùng với tên sản phẩm: chỉ dành cho chuột và chạm. --}}
                                <a href="{{ vani_route('storefront.product', $line['product']['slug']) }}" tabindex="-1" aria-hidden="true" class="block h-full">
                                    <img src="{{ $line['product']['image_url'] }}" alt="" width="{{ $productFrame['card']['width'] }}" height="{{ $productFrame['card']['height'] }}" decoding="async" class="h-full w-full object-cover">
                                </a>
                            @endif
                        </div>
                        <div class="min-w-0 wrap-anywhere {{ $unavailable ? 'opacity-60' : '' }}">
                            @if ($line['product'])
                                <a href="{{ vani_route('storefront.product', $line['product']['slug']) }}" class="text-sm font-normal text-primary"><span class="vani-hover-underline">{{ $line['product']['name'] }}</span></a>
                                <p class="mt-1 text-xs text-muted">{{ $line['product']['variant_label'] !== '' ? $line['product']['variant_label'].' · ' : '' }}{{ $line['sku'] }}</p>
                                <div class="mt-1 text-xs text-muted">@include('theme::partials.line-options', ['options' => $line['options']])</div>
                                @include('theme::partials.line-components', ['components' => $line['components']])
                            @else
                                <p class="vani-overline text-muted">{{ __('theme::cart.product_no_longer_available') }}</p>
                            @endif
                            @foreach (in_array('not_in_market', $line['issues'], true) ? ['not_in_market'] : $line['issues'] as $issue)
                                <p class="mt-1 text-xs text-danger">{{ __('storefront::messages.issue_'.$issue) }}</p>
                            @endforeach
                        </div>
                        <p class="text-sm tabular-nums text-foreground sm:col-start-5 sm:row-start-1 sm:min-w-24 sm:text-right" data-vani-value="line.total" data-vani-line="{{ $line['id'] }}" data-vani-amount="{{ $line['line_total']['amount'] ?? '' }}">{{ $line['line_total']['formatted'] ?? '—' }}</p>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 sm:contents">
                            <form action="{{ vani_route('storefront.cart.update', $line['id']) }}" method="post" class="sm:col-start-4 sm:row-start-1" data-cart-update-form data-line="{{ $line['id'] }}">
                                @csrf
                                <x-theme::quantity id="qty-{{ $line['id'] }}" name="quantity" :min="0" :max="20" :value="$line['quantity']" step="data-cart-step" :label="__('theme::common.quantity').' · '.($line['product']['name'] ?? $line['sku'])" data-autosubmit data-line="{{ $line['id'] }}" />
                            </form>
                            <form action="{{ vani_route('storefront.cart.remove', $line['id']) }}" method="post" class="sm:col-start-6 sm:row-start-1" data-cart-remove-form data-line="{{ $line['id'] }}">
                                @csrf
                                <button type="submit" class="vani-text-link min-w-11 justify-end text-xs text-muted">{{ __('theme::common.remove') }}</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- Cột phải: tóm tắt. `contents` dưới lg để thanh đáy dính theo cả vùng giỏ (giữ hành vi cũ). --}}
        <div class="contents lg:sticky lg:top-24 lg:block">
            <div class="mt-10 ml-auto flex max-w-md flex-col gap-5 bg-subtle p-5 text-sm sm:p-6 lg:mt-0 lg:max-w-none lg:p-8">
                <h2 class="vani-panel-title text-primary">{{ __('theme::checkout.order_summary') }}</h2>
                <div class="w-full">@include('theme::partials.cart-voucher', ['voucher' => $voucher ?? null])</div>
                <div class="space-y-3 border-t border-border pt-5">
                    <p class="flex items-baseline justify-between gap-4">
                        <span class="text-muted">{{ __('theme::cart.subtotal_selected_colon', ['count' => $cart['selected_count']]) }}</span>
                        <strong class="font-semibold tabular-nums text-foreground" data-vani-value="cart.selected_subtotal" data-vani-amount="{{ $cart['selected_subtotal']['amount'] }}">{{ $cart['selected_subtotal']['formatted'] }}</strong>
                    </p>
                    @if (($discountSummary['discount']['amount'] ?? 0) > 0)
                        <p class="flex items-baseline justify-between gap-4 text-olive">
                            <span>{{ __('theme::common.discount') }}</span>
                            <span class="tabular-nums">−{{ $discountSummary['discount']['formatted'] }}</span>
                        </p>
                        <p class="flex items-baseline justify-between gap-4 border-t border-border pt-3">
                            <span class="text-xs tracking-[0.12em] uppercase text-foreground">{{ __('theme::cart.estimated_total') }}</span>
                            <strong class="text-base font-semibold tabular-nums text-foreground">{{ $discountSummary['total']['formatted'] }}</strong>
                        </p>
                    @endif
                </div>
                @foreach ($cart['skipped_promotions'] ?? [] as $skipped)
                    <p class="text-xs leading-relaxed text-muted" data-pricing-note>{{ $skipped['message'] }}</p>
                @endforeach
                {{-- Chưa sẵn sàng: nút trên chọn lại mọi sản phẩm còn mua được; câu dưới giải thích cho khách. --}}
                @if (! $cart['checkout_ready'] && ($cart['payable_line_ids'] ?? []) !== [])
                    <p class="text-xs leading-relaxed text-muted">{{ __('theme::cart.checkout_all_hint') }}</p>
                @elseif (! $cart['checkout_ready'])
                    <p class="text-xs leading-relaxed text-danger">{{ __('theme::cart.fix_lines_before_checkout') }}</p>
                @endif
            </div>
            <div class="sticky bottom-0 z-20 mt-4 -mx-(--vani-page-gutter) grid grid-cols-[minmax(0,1fr)_auto] items-center gap-4 border-t border-border bg-background px-(--vani-page-gutter) pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] md:static md:mx-0 md:ml-auto md:max-w-md md:px-0 lg:mt-0 lg:max-w-none lg:border-t-0 lg:bg-subtle lg:px-8 lg:pt-4 lg:pb-8" data-cart-bottom>
                <div class="min-w-0">
                    @if (($discountSummary['discount']['amount'] ?? 0) > 0)
                        <span class="vani-overline block text-muted">{{ __('theme::cart.estimated_total') }}</span>
                        <strong class="mt-0.5 block text-base font-semibold tabular-nums text-foreground">{{ $discountSummary['total']['formatted'] }}</strong>
                    @else
                        <span class="vani-overline block text-muted">{{ __('theme::checkout.subtotal') }}</span>
                        <strong class="mt-0.5 block text-base font-semibold tabular-nums text-foreground">{{ $cart['selected_subtotal']['formatted'] }}</strong>
                    @endif
                </div>
                @include('theme::partials.checkout-button', ['cart' => $cart, 'size' => 'lg'])
            </div>
            <x-vani::hook-slot name="vani.storefront.cart.after_summary" :args="[$cart]" />
        </div>
    </div>
@endif
