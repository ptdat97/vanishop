{{--
    Toast: thông báo ngắn nổi giữa màn hình, tự đóng, không chặn thao tác trên trang. Layout in một <template>; js/toast.js
    nhân bản nó mỗi lần gọi `window.vani.toast.show(message, type, duration)` và chỉ điền chữ (không chèn HTML).
    Theme con đổi giao diện bằng cách ghi đè file này; cần giữ các thuộc tính data-vani-toast*.
--}}
<template data-vani-toast-template>
    <div class="vani-toast" popover="manual" data-vani-toast>
        @foreach (['success' => 'm5 12.5 4.5 4.5L19 7.5', 'error' => 'M12 7v6M12 16.5v.5', 'warning' => 'M12 7v6M12 16.5v.5', 'info' => 'M12 11v6M12 7.5V7'] as $type => $path)
            <svg class="vani-toast-icon" data-vani-toast-icon="{{ $type }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
        @endforeach
        <p data-vani-toast-message></p>
        <button type="button" class="vani-toast-close" data-vani-toast-close aria-label="{{ __('theme::common.close') }}"><x-theme::icon name="x" /></button>
    </div>
</template>
