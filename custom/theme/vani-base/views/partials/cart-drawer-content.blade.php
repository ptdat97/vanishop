{{-- Thông báo giỏ mini (đã thêm, lỗi số lượng, mất mạng): cart.js dựng từ <template> của theme::partials.notification; không có thông báo thì ẩn. --}}
@include('theme::partials.notification', ['messages' => [], 'fromFlash' => false, 'placeholders' => false, 'templates' => ['success', 'error'], 'class' => 'mx-4 mt-3 -mb-3 [&:not(:has(>[data-vani-notification]))]:hidden'])
<div class="flex min-h-0 flex-1 flex-col" data-vani-mini-cart-body aria-busy="true">
    <p class="p-4 text-sm text-slate-500">{{ __('theme::common.loading') }}</p>
</div>
