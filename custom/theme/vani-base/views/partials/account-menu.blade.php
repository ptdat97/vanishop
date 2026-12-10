{{-- Menu trang tài khoản. Điện thoại: nút mở/đóng danh sách (header.js — mountAccountMenu); máy tính và khi chưa có JS:
     danh sách luôn hiện. --}}
<div class="relative" data-vani-account-menu-root>
    <button type="button" hidden class="mb-2 w-full rounded border border-slate-200 px-3 py-2 text-left text-sm font-medium md:hidden" aria-controls="vani-account-menu-dropdown" aria-expanded="false" data-vani-account-menu-toggle>{{ __('theme::account.account_navigation') }}</button>
    <div id="vani-account-menu-dropdown" data-vani-account-menu-panel>
        @include('theme::partials.account-menu-links')
    </div>
</div>
