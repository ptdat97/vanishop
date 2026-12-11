import { computed, shallowRef, watch } from 'vue';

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
    const price = document.querySelector('[data-product-price]');
    const rangeHtml = document.querySelector('[data-variant-range-price]')?.innerHTML ?? price?.innerHTML ?? '';
    const hasVariantPrices = variants.some((variant) => variant.price_html !== null);
    const gallery = document.querySelector('[data-product-gallery]');
    const purchase = form.querySelector('[data-pdp-purchase]');
    const buyNow = form.querySelector('[data-pdp-buy-now]');
    const status = picker.querySelector('[data-variant-status]');
    const skuLabel = status.querySelector('[data-variant-sku]');
    const availability = status.querySelector('[data-variant-availability]');
    const reset = picker.querySelector('[data-variant-reset]');

    const selectedVariant = (values) => options.every(({ code }) => Object.hasOwn(values, code))
        ? variants.find((variant) => matches(variant, values))
        : undefined;

    if (variantId.value && selectedVariant(initial)?.purchasable) variantId.disabled = false;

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
                else if (!statuses.has(id)) statuses.set(id, 'sold_out');
            }

            for (const input of field.querySelectorAll('[data-option-id]')) {
                const id = Number(input.dataset.optionId);
                const key = statuses.get(id) ?? 'unavailable';
                const suffix = labels[key] ? ` ${labels[key]}` : '';
                if (select) {
                    input.textContent = names.get(id) + suffix;
                } else {
                    input.checked = id === values[code];
                    input.parentElement.dataset.optionStatus = key;
                    input.parentElement.querySelector('[data-option-status-name]').textContent = suffix;
                }
            }
            if (select) select.value = selected?.code ?? '';
        }

        const previousId = variantId.value;
        variantId.value = variant?.id ?? '';
        variantId.disabled = !variant?.purchasable;
        if (price && hasVariantPrices) price.innerHTML = variant?.price_html || rangeHtml;
        purchase.disabled = !canBuy || (variant != null && !variant.purchasable);
        purchase.textContent = labels[purchase.disabled ? 'out_of_stock' : 'add_to_cart'];
        if (buyNow) buyNow.disabled = purchase.disabled;
        status.hidden = !variant;
        if (reset) reset.hidden = Object.keys(values).length === 0;
        skuLabel.textContent = variant ? labels.sku.replace(':sku', variant.sku) : '';
        availability.textContent = variant?.availability ? ` · ${labels[variant.availability]}` : '';
        availability.classList.toggle('text-red-600', variant?.availability === 'out_of_stock');
        if (previousId !== variantId.value) variantId.dispatchEvent(new Event('change', { bubbles: true }));

        const url = new URL(window.location.href);
        if (variant) url.searchParams.set('sku', variant.sku);
        else url.searchParams.delete('sku');
        if (url.href !== window.location.href) window.history.replaceState(window.history.state, '', url);
    }

    watch(selection, sync, { flush: 'sync' });

    /** Lựa chọn sau khi chọn `id` ở trục `axis`: giữ giá trị vừa chọn, các trục cũ còn tương thích, tự chọn giá trị duy nhất. */
    const nextSelection = (axis, id) => {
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

        return kept;
    };

    const choose = (axis, id) => {
        selection.value = nextSelection(axis, id);
    };

    /**
     * Gallery theo trạng thái reactive: giá trị đang rê chuột (`hovered`) → ảnh của lựa chọn sẽ có nếu bấm (xem trước, chưa
     * chọn); không rê → ảnh của lựa chọn hiện tại. Chọn, chọn lại hay rê chuột đều chỉ đổi ref — `watch` đẩy ảnh ra gallery.
     */
    const hovered = shallowRef(null);
    const galleryImages = computed(() => {
        const values = hovered.value ? nextSelection(hovered.value.axis, hovered.value.id) : selection.value;

        return imagesFor(values, selectedVariant(values));
    });
    watch(galleryImages, (indexes) => {
        gallery?.dispatchEvent(new CustomEvent('vani:gallery-filter', { detail: { indexes } }));
    }, { flush: 'sync' });

    const preview = (axis, id) => {
        hovered.value = { axis, id };
    };
    const endPreview = () => {
        hovered.value = null;
    };

    /** "Chọn lại": bỏ mọi lựa chọn — sync gỡ `?sku=` khỏi URL, trả gallery về ảnh chung, ẩn nút. */
    const resetSelection = () => {
        selection.value = Object.create(null);
    };

    return { choose, reset: resetSelection, preview, endPreview };
}
