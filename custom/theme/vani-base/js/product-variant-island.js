import { shallowRef, watch } from 'vue';

const matches = (variant, selection, except) =>
    Object.entries(selection).every(([axis, id]) => axis === except || variant.values[axis] === id);

/** Vue giữ trạng thái lựa chọn. Các field Blade giữ nguyên node, thứ tự, focus và tên form. */
export function mountVariantIsland(form, picker, { options, variants, common_images: commonImages, can_buy: canBuy, labels }) {
    const axes = new Map([...picker.querySelectorAll('[data-option-axis]')].map((axis) => [axis.dataset.optionAxis, axis]));
    const initial = Object.create(null);
    for (const [code, field] of axes) {
        const selected = field.querySelector('input[checked], option[selected][data-option-id]');
        if (selected) initial[code] = Number(selected.dataset.optionId);
    }

    const selection = shallowRef(initial);
    const variantId = form.elements.namedItem('variant_id');
    // Ngăn "Thêm nhanh" có giá, ảnh riêng và không đổi địa chỉ trang đang mở.
    const scope = form.closest('[data-vani-product-scope]') ?? document;
    const price = scope.querySelector('[data-product-price]');
    const rangeHtml = scope.querySelector('[data-variant-range-price]')?.innerHTML ?? price?.innerHTML ?? '';
    const hasVariantPrices = variants.some((variant) => variant.price_html !== null);
    const gallery = scope.querySelector('[data-product-gallery]');
    const purchase = form.querySelector('[data-pdp-purchase]');
    const buyNow = form.querySelector('[data-pdp-buy-now]');
    const status = picker.querySelector('[data-variant-status]');
    const skuLabel = status.querySelector('[data-variant-sku]');
    const availability = status.querySelector('[data-variant-availability]');
    const reset = picker.querySelector('[data-variant-reset]');
    const setContents = scope.querySelector('[data-set-contents]');

    const selectedVariant = (values) => options.every(({ code }) => Object.hasOwn(values, code))
        ? variants.find((variant) => matches(variant, values))
        : undefined;

    if (variantId.value && selectedVariant(initial)?.purchasable) variantId.disabled = false;

    /** Chưa bán ở nơi giao đang chọn: SKU đang chọn, hoặc mọi SKU khi chưa chọn đủ — không ghi "Hết hàng". */
    const notInMarket = (variant) => (variant ? [variant] : variants).every(({ availability }) => availability === 'not_in_market');

    /**
     * Ảnh theo lựa chọn — cùng quy tắc với VariantSelector::imagesFor (PHP): đủ trục → ảnh SKU; chọn dở → ảnh riêng của mọi SKU
     * khớp (thứ tự SKU, không trùng); không có, hoặc không thu hẹp được (bằng ảnh riêng của mọi SKU) → ảnh chung.
     */
    const ownImages = (list) => [...new Set(list.filter((variant) => variant.own_images).flatMap((variant) => variant.images))];
    const allOwnImages = ownImages(variants).length;
    function imagesFor(values, variant) {
        if (variant) return variant.images;
        if (Object.keys(values).length === 0) return commonImages;
        const picked = ownImages(variants.filter((candidate) => matches(candidate, values)));

        return picked.length === 0 || picked.length === allOwnImages ? commonImages : picked;
    }

    function sync(values) {
        const variant = selectedVariant(values);
        const images = imagesFor(values, variant);

        for (const { code, values: choices } of options) {
            const field = axes.get(code);
            const selected = choices.find(({ id }) => id === values[code]);
            field.toggleAttribute('data-missing', !selected);
            field.querySelector('[data-selected-option]').textContent = selected ? `: ${selected.name}` : '';
            const select = field.querySelector('select');
            const names = new Map(choices.map(({ id, name }) => [id, name]));
            const statuses = new Map();
            for (const candidate of variants) {
                if (!matches(candidate, values, code)) continue;
                const id = candidate.values[code];
                if (candidate.purchasable) statuses.set(id, 'available');
                else if (!statuses.has(id) && candidate.availability !== 'not_in_market') statuses.set(id, 'sold_out');
            }

            for (const input of field.querySelectorAll('[data-option-id]')) {
                const id = Number(input.dataset.optionId);
                const key = statuses.get(id) ?? 'unavailable';
                if (select) {
                    input.textContent = names.get(id) + (labels[key] ? ` ${labels[key]}` : '');
                } else {
                    input.checked = id === values[code];
                    input.parentElement.dataset.optionStatus = key;
                }
            }
            if (select) select.value = selected?.code ?? '';
        }

        const previousId = variantId.value;
        variantId.value = variant?.id ?? '';
        variantId.disabled = !variant?.purchasable;
        if (price && hasVariantPrices) price.innerHTML = variant?.price_html || rangeHtml;
        purchase.disabled = !canBuy || (variant != null && !variant.purchasable);
        purchase.textContent = labels[purchase.disabled ? (notInMarket(variant) ? 'not_in_market' : 'out_of_stock') : 'add_to_cart'];
        if (buyNow) buyNow.disabled = purchase.disabled;
        status.hidden = !variant;
        if (reset) reset.hidden = Object.keys(values).length === 0;
        skuLabel.textContent = variant ? labels.sku.replace(':sku', variant.sku) : '';
        availability.textContent = variant?.availability ? ` · ${labels[variant.availability]}` : '';
        availability.classList.toggle('text-red-600', variant?.availability === 'out_of_stock');
        // Chưa chọn đủ: giữ danh sách món đang hiện, ẩn cỡ/màu của món. Biến thể bán thường không có danh sách.
        setContents?.toggleAttribute('data-unselected', !variant);
        if (variant && setContents) {
            const lists = [...setContents.querySelectorAll('[data-set-variant]')];
            for (const list of lists) list.hidden = Number(list.dataset.setVariant) !== variant.id;
            setContents.hidden = lists.every((list) => list.hidden);
        }
        if (previousId !== variantId.value) variantId.dispatchEvent(new Event('change', { bubbles: true }));

        if (scope === document) {
            const url = new URL(window.location.href);
            if (variant) url.searchParams.set('sku', variant.sku);
            else url.searchParams.delete('sku');
            if (url.href !== window.location.href) window.history.replaceState(window.history.state, '', url);
        }
        gallery?.dispatchEvent(new CustomEvent('vani:gallery-filter', { detail: { indexes: images } }));
    }

    watch(selection, sync, { flush: 'sync' });

    const choose = (axis, id) => {
        // Giữ giá trị vừa chọn, sau đó giữ các trục cũ còn tương thích và tự chọn giá trị duy nhất.
        const kept = Object.assign(Object.create(null), { [axis]: id });
        for (const { code } of options) {
            if (code === axis || !Object.hasOwn(selection.value, code)) continue;
            const previous = selection.value[code];
            if (variants.some((variant) => matches(variant, { ...kept, [code]: previous }))) kept[code] = previous;
        }
        for (const { code, values } of options) {
            if (Object.hasOwn(kept, code)) continue;
            const reachable = values.filter((value) => variants.some((variant) => variant.values[code] === value.id && matches(variant, kept)));
            if (reachable.length === 1) kept[code] = reachable[0].id;
        }
        selection.value = kept;
    };

    /** "Chọn lại": bỏ mọi lựa chọn — sync gỡ `?sku=` khỏi URL, trả gallery về ảnh chung, ẩn nút. */
    const resetSelection = () => {
        selection.value = Object.create(null);
    };

    return { choose, reset: resetSelection };
}
