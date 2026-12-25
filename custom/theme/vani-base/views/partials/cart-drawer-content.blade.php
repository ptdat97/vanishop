{{-- Kết quả thao tác trong giỏ mini: chỉ báo cho trình đọc màn hình; lỗi: toast (cart.js). --}}
<p class="sr-only" role="status" data-vani-cart-status></p>
<div class="flex min-h-0 flex-1 flex-col" data-vani-mini-cart-body aria-busy="true">
    <p class="p-4 text-sm text-muted">{{ __('theme::common.loading') }}</p>
</div>
