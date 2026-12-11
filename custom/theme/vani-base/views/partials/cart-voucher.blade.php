{{--
    Mã giảm giá của giỏ (0.3.93) — trang giỏ và giỏ mini dùng chung. Form POST; app.js gửi JSON.
    $voucher: null | {code, codes: [{code, discount}], can_add, discount, total, rejection} (mã lưu trên giỏ, ADR-044).
    $context: cart (vani-base chỉ dùng ở trang giỏ; theme con đặt `mini_cart` cho giỏ mini — id popup riêng).
    0.5.194: tối đa một mã giảm giá sản phẩm + một mã giảm phí giao; mỗi mã có nút bỏ riêng, mã cùng loại bị từ chối.
    0.5.196: gọn thành một dòng, chi tiết (mã đang dùng, ô nhập, ví mã của plugin qua slot voucher.picker) trong popup.
--}}
<div data-cart-voucher>
    @include('theme::partials.voucher-trigger', ['dialogId' => 'voucher-dialog-'.($context ?? 'cart'), 'codes' => $voucher['codes'] ?? []])
    <x-theme::modal :id="'voucher-dialog-'.($context ?? 'cart')" :title="__('theme::common.discount_code')" class="vani-voucher-dialog" data-voucher-dialog :data-vani-modal-autoopen="$errors->has('code')">
        @include('theme::partials.cart-voucher-dialog', ['voucher' => $voucher, 'context' => $context ?? 'cart'])
    </x-theme::modal>
</div>
