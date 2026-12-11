{{--
    Thân trang giỏ (0.3.94) — trang `pages.cart` và JSON của CartController (`page_html`, khi JS trên trang giỏ gửi
    `X-Vani-Cart-View: page`) dùng chung: app.js thay vùng [data-vani-cart-page] sau mỗi thao tác, không tải lại trang.
    $cart: null | giỏ (CartPresenter::present) · $voucher: null | CartVoucher::preview.

    Bố cục flat luxury: từ lg chia 2 cột — trái là danh sách sản phẩm, phải là tóm tắt + nút thanh toán (dính khi cuộn).
    Dưới lg, cột phải dùng `display: contents` để thanh đáy [data-cart-bottom] vẫn dính theo cả vùng giỏ như trước.
--}}
@php
    $overlineClass = 'text-[0.6875rem] font-medium uppercase tracking-[0.14em]';
@endphp
<p role="alert" class="mb-6 rounded-[var(--radius-theme)] border-l-2 border-red-600 bg-red-50/70 px-4 py-3 text-sm text-red-700" data-vani-cart-error hidden></p>
@if ($cart === null || $cart['lines'] === [])
    @include('theme::partials.empty-state', [
        'emptyMessage' => __('theme::cart.cart_empty'),
        'emptyClass' => 'bg-subtle px-6 py-20 text-center text-sm tracking-[0.04em] text-slate-600',
        'emptyAction' => ['url' => vani_route('storefront.home'), 'label' => __('theme::cart.continue_shopping')],
    ])
    <x-vani::hook-slot name="vani.storefront.cart.empty" />
@else
    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_24rem] lg:items-start lg:gap-12 xl:grid-cols-[minmax(0,1fr)_26rem] xl:gap-16">
        {{-- Cột trái: dòng sản phẩm --}}
        <div class="min-w-0">
            <x-vani::hook-slot name="vani.storefront.cart.before_lines" :args="[$cart]" />
            {{-- Chọn dòng để thanh toán (§3.8): ô chọn thuộc form này qua thuộc tính form=, JS tự gửi khi đổi. --}}
            <form id="cart-selection" action="{{ vani_route('storefront.cart.select') }}" method="post" class="mb-2 flex items-center gap-4">
                @csrf
                <label class="flex min-h-11 cursor-pointer items-center gap-3 {{ $overlineClass }} text-slate-600">
                    <input id="cart-select-all" type="checkbox" class="size-4 rounded-none accent-primary" data-select-all @checked(collect($cart['lines'])->every(fn ($line) => $line['selected'] || in_array('unavailable', $line['issues'], true)))>
                    {{ __('theme::cart.select_all') }}
                </label>
            </form>
            <ul class="divide-y divide-border border-y border-border">
                @foreach ($cart['lines'] as $line)
                    <li class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-4 gap-y-3 py-6 sm:grid-cols-[auto_minmax(0,1fr)_auto_auto_auto] sm:gap-x-6">
                        @php($unavailable = in_array('unavailable', $line['issues'], true))
                        <label class="col-start-1 row-start-1 flex min-h-11 min-w-11 cursor-pointer items-center justify-center self-start">
                            <span class="sr-only">{{ __('theme::cart.select_checkout') }} · {{ $line['product']['name'] ?? $line['sku'] }}</span>
                            <input id="cart-select-{{ $line['id'] }}" type="checkbox" name="lines[]" value="{{ $line['id'] }}" form="cart-selection" data-select-line class="size-4 rounded-none accent-primary disabled:opacity-40" @checked($line['selected']) @disabled($unavailable)>
                        </label>
                        <div class="col-span-2 min-w-0 wrap-anywhere sm:col-span-1 {{ $unavailable ? 'opacity-60' : '' }}">
                            @if ($line['product'])
                                <a href="{{ vani_route('storefront.product', $line['product']['slug']) }}" class="text-sm font-medium uppercase tracking-[0.08em] text-slate-900 underline-offset-4 hover:underline">{{ $line['product']['name'] }}</a>
                                <p class="mt-1 text-xs tracking-[0.04em] text-slate-500">{{ $line['product']['variant_label'] !== '' ? $line['product']['variant_label'].' · ' : '' }}{{ $line['sku'] }}</p>
                                <div class="mt-1 text-xs text-slate-500">@include('theme::partials.line-options', ['options' => $line['options']])</div>
                            @else
                                <p class="text-sm font-medium uppercase tracking-[0.08em] text-slate-500">{{ __('theme::cart.product_no_longer_available') }}</p>
                            @endif
                            @foreach ($line['issues'] as $issue)
                                <p class="mt-1 text-xs text-red-600">{{ __('storefront::messages.issue_'.$issue) }}</p>
                            @endforeach
                        </div>
                        {{-- Bộ tăng/giảm số lượng dạng khối liền, viền mảnh --}}
                        <form action="{{ vani_route('storefront.cart.update', $line['id']) }}" method="post" class="col-span-2 col-start-1 row-start-2 flex w-fit items-stretch justify-self-start rounded-[var(--radius-theme)] border border-border sm:col-span-1 sm:col-start-3 sm:row-start-1" data-cart-update-form data-line="{{ $line['id'] }}">
                            @csrf
                            <button id="qty-less-{{ $line['id'] }}" type="button" data-js-only data-cart-step="-1" aria-controls="qty-{{ $line['id'] }}" @if ($line['quantity'] <= 1) aria-disabled="true" @endif
                                aria-label="{{ __('theme::cart.decrease_quantity') }}" class="size-11 shrink-0 text-slate-700 transition-colors hover:bg-subtle aria-disabled:cursor-not-allowed aria-disabled:opacity-40 aria-disabled:hover:bg-transparent">−</button>
                            <label for="qty-{{ $line['id'] }}" class="sr-only">{{ __('theme::common.quantity') }} · {{ $line['product']['name'] ?? $line['sku'] }}</label>
                            <input id="qty-{{ $line['id'] }}" name="quantity" type="number" min="0" max="20" value="{{ $line['quantity'] }}" inputmode="numeric" data-autosubmit data-line="{{ $line['id'] }}" class="min-h-11 w-11 border-0 bg-transparent text-center text-base tabular-nums [appearance:textfield] focus:ring-0 focus-visible:outline-1 focus-visible:-outline-offset-1 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                            <button id="qty-more-{{ $line['id'] }}" type="button" data-js-only data-cart-step="1" aria-controls="qty-{{ $line['id'] }}" @if ($line['quantity'] >= 20) aria-disabled="true" @endif
                                aria-label="{{ __('theme::cart.increase_quantity') }}" class="size-11 shrink-0 text-slate-700 transition-colors hover:bg-subtle aria-disabled:cursor-not-allowed aria-disabled:opacity-40 aria-disabled:hover:bg-transparent">+</button>
                        </form>
                        <p class="col-start-3 row-start-2 text-right text-sm font-medium tabular-nums text-slate-900 sm:col-start-4 sm:row-start-1 sm:min-w-24" data-vani-value="line.total" data-vani-line="{{ $line['id'] }}" data-vani-amount="{{ $line['line_total']['amount'] ?? '' }}">{{ $line['line_total']['formatted'] ?? '—' }}</p>
                        <form action="{{ vani_route('storefront.cart.remove', $line['id']) }}" method="post" class="col-span-2 col-start-2 row-start-3 justify-self-end sm:col-span-1 sm:col-start-5 sm:row-start-1" data-cart-remove-form data-line="{{ $line['id'] }}">
                            @csrf
                            <button type="submit" class="vani-text-link min-h-11 {{ $overlineClass }} text-slate-500 underline underline-offset-4 hover:text-accent">{{ __('theme::common.remove') }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <x-vani::hook-slot name="vani.storefront.cart.after_lines" :args="[$cart]" />
        </div>

        {{-- Cột phải: tóm tắt. `contents` dưới lg để thanh đáy dính theo cả vùng giỏ (giữ hành vi cũ). --}}
        <div class="contents lg:sticky lg:top-8 lg:block">
            <div class="mt-10 ml-auto flex max-w-md flex-col gap-5 rounded-[var(--radius-theme)] bg-subtle p-5 text-sm sm:p-6 lg:mt-0 lg:max-w-none lg:rounded-b-none lg:p-8">
                <div class="w-full">@include('theme::partials.cart-voucher', ['voucher' => $voucher ?? null])</div>
                <div class="space-y-3 border-t border-border pt-5">
                    <p class="flex items-baseline justify-between gap-4">
                        <span class="text-slate-600">{{ __('theme::cart.subtotal_selected_colon', ['count' => $cart['selected_count']]) }}</span>
                        <strong class="font-medium tabular-nums text-slate-900" data-vani-value="cart.selected_subtotal" data-vani-amount="{{ $cart['selected_subtotal']['amount'] }}">{{ $cart['selected_subtotal']['formatted'] }}</strong>
                    </p>
                    @if (($discountSummary['discount']['amount'] ?? 0) > 0)
                        <p class="flex items-baseline justify-between gap-4 text-emerald-700">
                            <span>{{ __('theme::common.discount') }}</span>
                            <span class="tabular-nums">−{{ $discountSummary['discount']['formatted'] }}</span>
                        </p>
                        <p class="flex items-baseline justify-between gap-4 border-t border-border pt-3">
                            <span class="{{ $overlineClass }} text-slate-900">{{ __('theme::cart.estimated_total') }}</span>
                            <strong class="text-base font-semibold tabular-nums text-slate-900">{{ $discountSummary['total']['formatted'] }}</strong>
                        </p>
                    @endif
                </div>
                @foreach ($cart['skipped_promotions'] ?? [] as $skipped)
                    <p class="text-xs leading-relaxed text-slate-500" data-pricing-note>{{ $skipped['message'] }}</p>
                @endforeach
                {{-- Chưa sẵn sàng: nút trên chọn lại mọi sản phẩm còn mua được; câu dưới giải thích cho khách. --}}
                @if (! $cart['checkout_ready'] && ($cart['payable_line_ids'] ?? []) !== [])
                    <p class="text-xs leading-relaxed text-slate-600">{{ __('theme::cart.checkout_all_hint') }}</p>
                @elseif (! $cart['checkout_ready'])
                    <p class="text-xs leading-relaxed text-red-600">{{ __('theme::cart.fix_lines_before_checkout') }}</p>
                @endif
            </div>
            <div class="sticky bottom-0 z-20 mt-4 -mx-4 grid grid-cols-[minmax(0,1fr)_auto] items-center gap-4 border-t border-border bg-surface px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] md:static md:mx-0 md:ml-auto md:max-w-md md:px-0 lg:mt-0 lg:max-w-none lg:rounded-b-[var(--radius-theme)] lg:bg-subtle lg:px-8 lg:pt-6 lg:pb-8" data-cart-bottom>
                <div class="min-w-0">
                    @if (($discountSummary['discount']['amount'] ?? 0) > 0)
                        <span class="block {{ $overlineClass }} text-slate-500">{{ __('theme::cart.estimated_total') }}</span>
                        <strong class="mt-0.5 block text-base font-semibold tabular-nums text-slate-900">{{ $discountSummary['total']['formatted'] }}</strong>
                    @else
                        <span class="block {{ $overlineClass }} text-slate-500">{{ __('theme::checkout.subtotal') }}</span>
                        <strong class="mt-0.5 block text-base font-semibold tabular-nums text-slate-900">{{ $cart['selected_subtotal']['formatted'] }}</strong>
                    @endif
                </div>
                @include('theme::partials.checkout-button', ['cart' => $cart, 'class' => 'vani-button-primary h-12 rounded-[var(--radius-theme)] px-5 text-[0.8125rem] font-medium uppercase tracking-[0.16em] sm:px-8'])
            </div>
            <x-vani::hook-slot name="vani.storefront.cart.after_summary" :args="[$cart]" />
        </div>
    </div>
@endif