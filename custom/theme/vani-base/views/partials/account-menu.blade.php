{{-- Menu trang tài khoản: <details>. Điện thoại: <summary> "Điều hướng tài khoản" mở / đóng danh sách thành dropdown (không cần
     JS; header.js thêm Escape trả focus, bấm ra ngoài thì đóng). Máy tính: danh sách luôn hiện, ẩn <summary> (css/app.css). --}}
<details class="relative" data-vani-account-menu-root>
    <summary class="vani-summary vani-overline mb-2 min-h-11 border-y border-border px-3 py-2">{{ __('theme::account.account_navigation') }}<x-theme::icon name="chevron-down" class="size-4 shrink-0 text-muted transition-transform" stroke-width="1.35" data-chevron /></summary>
    <div id="vani-account-menu-dropdown" data-vani-account-menu-panel>
        @include('theme::partials.account-menu-links')
    </div>
</details>
