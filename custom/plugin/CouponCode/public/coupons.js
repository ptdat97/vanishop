/*
 * vani.coupon-code: nút "Dùng" / "Chọn mã tốt nhất" của ví voucher và nút "Sao chép mã". Gắn một lần cho cả trang (event
 * delegation): vùng ví được dựng lại khi giỏ đổi (page_html) thì nút mới vẫn chạy.
 *  - Trang checkout: điền mã vào ô mã của Core rồi bấm "Áp dụng" (tính lại báo giá như khách tự nhập); "Đổi sang mã này"
 *    thêm trường `voucher_replace`.
 *  - Trang giỏ: window.vani.cart.applyVoucher(code, replace) — Core lưu mã và dựng lại trang giỏ.
 */
(() => {
    if (window.vaniCouponCode) {
        return;
    }
    window.vaniCouponCode = true;
    const toast = (message, type = 'success') => window.vani?.toast?.show?.(message, type);

    document.addEventListener('click', (event) => {
        const use = event.target.closest('[data-vani-coupon-use]');
        if (use) {
            event.preventDefault();
            const code = use.dataset.vaniCouponUse;
            // Mã cùng loại với mã đang gắn (Core 0.5.194): "Đổi sang mã này" gửi kèm mã bị thay.
            const replace = use.dataset.vaniCouponReplace || null;
            const checkoutInput = document.getElementById('voucher_code');
            const quote = checkoutInput?.form?.querySelector('button[name="action"][value="quote"]');
            if (checkoutInput && quote) {
                checkoutInput.value = code;
                if (replace) {
                    const field = document.createElement('input');
                    Object.assign(field, { type: 'hidden', name: 'voucher_replace', value: replace });
                    checkoutInput.form.append(field);
                }
                quote.click();
                return;
            }
            use.disabled = true;
            window.vani?.cart
                ?.applyVoucher(code, replace)
                .then((state) => state?.message && toast(state.message))
                .catch((error) => toast(error.errors?.code?.[0] ?? error.message, 'error'))
                .finally(() => {
                    use.disabled = false;
                });
            return;
        }
        const copy = event.target.closest('[data-vani-coupon-copy]');
        if (copy) {
            event.preventDefault();
            navigator.clipboard?.writeText(copy.dataset.vaniCouponCopy).then(() => document.dispatchEvent(new CustomEvent('vani:toast', { detail: { id: 'vani.coupon-code:copied' } })));
        }
    });
})();
