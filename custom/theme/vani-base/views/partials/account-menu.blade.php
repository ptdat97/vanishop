{{-- Menu trang tài khoản: <details>. Điện thoại: <summary> "Điều hướng tài khoản" mở / đóng danh sách thành dropdown (không cần
     JS; header.js thêm Escape trả focus, bấm ra ngoài thì đóng). Máy tính: danh sách luôn hiện, ẩn <summary> (css/app.css). --}}
<details class="relative" data-vani-account-menu-root>
    <summary class="vani-summary mb-2 rounded border border-slate-200 px-3 py-2 text-sm font-medium">{{ __('theme::account.account_navigation') }}<svg class="size-4 shrink-0 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg></summary>
    <div id="vani-account-menu-dropdown" data-vani-account-menu-panel>
        @include('theme::partials.account-menu-links')
    </div>
</details>
