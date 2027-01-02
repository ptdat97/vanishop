@extends('theme::layouts.app')

@section('title', __('theme::common.order_title', ['number' => $order['number']]))

@section('content')
    <x-theme::page-title :title="__('theme::order.thank_you')">
        {{ __('theme::order.order_number_label') }} <strong data-order-number>{{ $order['number'] }}</strong> @include('theme::partials.copy-button', ['value' => $order['number'], 'label' => __('theme::order.order_number')]) · <span data-vani-value="order.status" data-vani-code="{{ $order['order_status'] ?? '' }}">{{ $order['status']['label'] ?? $order['order_status'] }}</span>
    </x-theme::page-title>

    @if (($payment['status'] ?? null) === 'paid')
        <x-theme::alert type="success" as="p" class="mb-6">{{ __('theme::order.payment_received') }}</x-theme::alert>
    @elseif (($payment['retryable'] ?? false) && (($payment['action']['type'] ?? null) === 'redirect' || ($payment['status'] ?? null) === 'failed' || ($payment['action'] ?? null) === null))
        {{-- Thanh toán lại (§3.11-2): luôn qua POST để lấy link mới của cổng (link cũ có thể hết hạn); lỗi → lượt thanh toán mới. --}}
        <x-theme::alert type="warning" as="section" class="mb-6" data-payment-retry>
            <p class="mb-3">{{ ($payment['status'] ?? null) === 'failed' ? __('theme::order.payment_was_not_successful') : __('theme::order.order_awaiting_payment') }}</p>
            @if ($payment['error'] ?? null)<p class="mb-3 text-danger">{{ $payment['error'] }}</p>@endif
            @if ($payment['expires_at'] ?? null)<p class="mb-3" data-payment-deadline>{{ __('theme::order.payment_deadline', ['time' => vani_date($payment['expires_at'], 'datetime')]) }}</p>@endif
            <form action="{{ vani_route('storefront.order.pay', $order['id']) }}" method="post">
                @csrf
                <x-theme::button type="submit">{{ ($payment['status'] ?? null) === 'failed' ? __('theme::order.try_payment_again') : __('theme::order.pay_now') }}</x-theme::button>
            </form>
        </x-theme::alert>
    @elseif (($payment['status'] ?? null) === 'pending' && ! empty($payment['action']['qr_image']))
        <x-theme::alert type="warning" as="section" class="mb-6" data-payment-qr>
            <h2 class="vani-panel-title mb-2">{{ __('theme::order.scan_pay') }}</h2>
            <p class="mb-3">{{ __('theme::order.scan_pay_hint') }}</p>
            <img src="{{ $payment['action']['qr_image'] }}" alt="{{ __('theme::order.payment_qr_alt', ['number' => $order['number']]) }}" width="224" height="224" class="h-56 w-56 object-contain">
            {{-- Ảnh vẽ tại máy chủ mới tải về được; link ảnh của cổng khác nguồn thì trình duyệt bỏ qua `download`. --}}
            @if (str_starts_with($payment['action']['qr_image'], 'data:'))
                <a href="{{ $payment['action']['qr_image'] }}" download="qr-{{ $order['number'] }}.png" class="vani-text-link mt-3 inline-block">{{ __('theme::order.save_qr') }}</a>
            @endif
        </x-theme::alert>
    @endif

    @if (($payment['action']['instructions'] ?? null) !== null && ($payment['status'] ?? null) !== 'paid')
        <x-theme::alert type="warning" as="section" class="mb-6">
            <h2 class="vani-panel-title mb-2">{{ __('theme::order.payment_instructions') }}</h2>
            @if ($payment['expires_at'] ?? null)<p class="mb-3" data-payment-deadline>{{ __('theme::order.payment_deadline', ['time' => vani_date($payment['expires_at'], 'datetime')]) }}</p>@endif
            <dl class="grid grid-cols-[minmax(0,8rem)_minmax(0,1fr)] items-center gap-x-4 gap-y-3 sm:grid-cols-[11rem_minmax(0,1fr)]" data-payment-instructions>
                @foreach ($payment['action']['instructions'] as $field => $value)
                    @php($label = $payment['action']['instruction_labels'][$field] ?? $field)
                    <dt class="text-muted">{{ $label }}</dt>
                    <dd class="flex items-center gap-2 font-semibold text-foreground">
                        {{-- Số tiền in theo định dạng tiền, chép số thô để dán vào ứng dụng ngân hàng. --}}
                        <span class="min-w-0 wrap-break-word">{{ $field === 'amount' ? ($payment['amount']['formatted'] ?? $value) : $value }}</span>
                        @if (in_array($field, ['account_number', 'amount', 'transfer_content'], true))
                            @include('theme::partials.copy-button', ['value' => $value, 'label' => $label])
                        @endif
                    </dd>
                @endforeach
            </dl>
        </x-theme::alert>
    @endif

    @if ($payment['switchable_to_cod'] ?? false)
        {{-- Đổi chuyển khoản sang trả khi nhận hàng: mở ra mới thấy số tiền và nút xác nhận. Không cần JS. --}}
        <details class="mb-6 rounded-theme bg-subtle p-4 text-sm" data-switch-to-cod>
            <summary class="cursor-pointer font-semibold text-foreground">{{ __('theme::order.switch_to_cod') }}</summary>
            <form action="{{ vani_route('storefront.order.cod', $order['id']) }}" method="post" class="mt-3">
                @csrf
                <p class="mb-3">{{ __('theme::order.switch_to_cod_hint', ['amount' => $payment['amount']['formatted'] ?? '']) }}</p>
                <x-theme::button type="submit" size="sm">{{ __('theme::order.switch_to_cod_confirm') }}</x-theme::button>
            </form>
        </details>
    @endif

    <x-vani::hook-slot name="vani.storefront.order.before_summary" :args="[$order]" />
    @include('theme::partials.order-summary')
    @include('theme::partials.order-receipt')
    @include('theme::partials.order-returns')

    <x-vani::hook-slot name="vani.storefront.order.after_summary" :args="[$order]" />

    <div class="mt-10 flex flex-col gap-4 border-t border-border pt-8 text-sm sm:flex-row sm:items-center sm:justify-between" data-order-next>
        <p class="text-muted">{{ __('theme::order.keep_number') }} <a href="{{ vani_route('storefront.track') }}" class="vani-text-link">{{ __('theme::common.track_order') }}</a></p>
        <x-theme::button variant="secondary" :href="vani_route('storefront.home')" width="responsive">{{ __('theme::cart.continue_shopping') }}</x-theme::button>
    </div>
@endsection
