/*
 * Bộ chọn biến thể tương tác (ProductVariantPicker.vue). Runtime Vue ~129 KB nên không tải lúc mở trang (ngân sách JS mobile
 * 64 KB — StorefrontMobileBudgetTest): bộ chọn HTML server render dùng được ngay, Vue chỉ tải khi khách chạm/rê/focus vào
 * bộ chọn rồi tiếp quản lựa chọn hiện tại. Vue báo SKU đang chọn; ở đây áp ra phần ngoài bộ chọn:
 *   giá (`[data-product-price]`), nút mua (khoá khi SKU hết hàng), URL `?sku=`, câu nhắc chọn trục còn thiếu, và gallery
 *   qua sự kiện `vani:gallery-filter` (detail.indexes = chỉ số slide, null = cả gallery — product.js xử lý).
 */
const TRIGGERS = ['pointerdown', 'mouseenter', 'focusin', 'keydown', 'change'];

/** Lựa chọn đang có trên bộ chọn HTML: SKU đã chọn (đủ mọi trục), nếu chưa thì giá trị trục đầu. */
function currentSelection(form, state) {
    const selected = form.querySelector('input[name="variant_id"]:checked, input[type="hidden"][name="variant_id"]') ?? form.querySelector('select[name="variant_id"]');
    const variant = selected?.value ? state.variants.find((candidate) => String(candidate.id) === selected.value) : null;
    if (variant) return { ...variant.values };

    const primary = state.options[0];
    const choice = form.querySelector('input[data-primary]:checked') ?? form.querySelector('select option[data-primary]:checked');
    const value = primary?.values.find((candidate) => candidate.code === choice?.dataset.optionValue);

    return primary && value ? { [primary.code]: value.id } : {};
}

export function mountVariantPickers() {
    document.querySelectorAll('form[data-variant-form]').forEach((form) => {
        const picker = form.querySelector('[data-variant-picker]');
        const source = form.querySelector('script[data-variant-state]');
        if (!picker || !source) return;

        const price = document.querySelector('[data-product-price]');
        const rangeHtml = price?.innerHTML ?? '';
        const gallery = document.querySelector('[data-product-gallery]');
        const purchase = form.querySelector('[data-pdp-purchase]');
        const buyNow = form.querySelector('button[name="buy_now"]');
        let changedBeforeMount = false;
        const noteChange = () => {
            changedBeforeMount = true;
        };
        form.addEventListener('change', noteChange);

        const apply = (state, { variant, images, missing }) => {
            if (price) price.innerHTML = variant?.price_html || rangeHtml;
            if (state.can_buy && state.in_stock && purchase) {
                const soldOut = variant !== null && !variant.purchasable;
                purchase.disabled = soldOut;
                purchase.textContent = soldOut ? state.labels.out_of_stock : state.labels.add_to_cart;
                if (buyNow) buyNow.disabled = soldOut;
            }
            if (missing.length) form.dataset.chooseMessage = state.labels.choose.replace(':name', missing.join(', '));
            const url = new URL(window.location.href);
            if (variant) url.searchParams.set('sku', variant.sku);
            else url.searchParams.delete('sku');
            if (url.href !== window.location.href) window.history.replaceState(window.history.state, '', url);
            gallery?.dispatchEvent(new CustomEvent('vani:gallery-filter', { detail: { indexes: images } }));
        };

        const start = () => {
            TRIGGERS.forEach((type) => picker.removeEventListener(type, start));
            Promise.all([import('vue'), import('./ProductVariantPicker.vue')])
                .then(([{ createApp }, { default: ProductVariantPicker }]) => {
                    const state = JSON.parse(source.textContent || '{}');
                    const hadFocus = picker.contains(document.activeElement);
                    createApp(ProductVariantPicker, {
                        state,
                        initial: currentSelection(form, state),
                        onChange: (change) => apply(state, change),
                        // Khách đã đổi lựa chọn trên bộ chọn HTML trong lúc tải: áp ngay ảnh/giá/URL theo lựa chọn đó.
                        onReady: (change) => {
                            form.removeEventListener('change', noteChange);
                            if (changedBeforeMount) apply(state, change);
                        },
                    }).mount(picker);
                    if (hadFocus) picker.querySelector('input:checked, select, input')?.focus({ preventScroll: true });
                })
                .catch((error) => console.error('Không tải được bộ chọn biến thể.', error)); // vẫn dùng bộ chọn HTML
        };
        TRIGGERS.forEach((type) => picker.addEventListener(type, start, { passive: true }));
    });
}
