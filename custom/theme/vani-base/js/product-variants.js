const TRIGGERS = ['pointerdown', 'mouseenter', 'focusin', 'keydown', 'change'];
const states = new WeakMap();

export function readVariantState(form) {
    const source = form?.querySelector('script[data-variant-state]');
    if (!source) return null;
    if (!states.has(source)) states.set(source, JSON.parse(source.textContent));
    return states.get(source);
}

export function mountVariantPickers() {
    document.querySelectorAll('form[data-variant-form]').forEach((form) => {
        const picker = form.querySelector('[data-variant-picker]');
        if (!picker || !form.querySelector('script[data-variant-state]')) return;
        const fields = [...picker.querySelectorAll('[data-option-axis]')];
        const error = form.querySelector('[data-vani-error-for="variant_id"]');
        form.addEventListener('submit', (event) => {
            const missing = fields.filter((field) => !field.querySelector('input:checked, option[data-option-id]:checked'));
            if (!missing.length) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            const [first] = missing;
            first.setAttribute('aria-invalid', 'true');
            first.setAttribute('aria-describedby', error.id);
            first.classList.add('rounded', 'ring-2', 'ring-red-500', 'ring-offset-4');
            const { options, labels } = readVariantState(form);
            const names = options.filter(({ code }) => missing.some((field) => field.dataset.optionAxis === code)).map(({ name }) => name);
            error.textContent = labels.choose.replace(':name', names.join(', '));
            error.hidden = false;
            first.querySelector('input, select')?.focus();
        }, { capture: true });

        let island;
        const pending = [];
        const clearError = () => {
            for (const field of fields) {
                field.removeAttribute('aria-invalid');
                field.removeAttribute('aria-describedby');
                field.classList.remove('rounded', 'ring-2', 'ring-red-500', 'ring-offset-4');
            }
            error.hidden = true;
        };
        const run = (action) => (island ? action(island) : pending.push(action));
        picker.querySelector('[data-variant-reset]')?.addEventListener('click', () => {
            clearError();
            run((api) => api.reset());
            fields[0]?.querySelector('input, select')?.focus();
        });
        // Rê chuột (chuột thật, không phải chạm) lên ô giá trị: gallery xem trước ảnh; rời ô → ảnh của lựa chọn hiện tại.
        let hovered = null;
        picker.addEventListener('pointerover', (event) => {
            if (event.pointerType !== 'mouse') return;
            const choice = event.target.closest?.('label')?.querySelector('input[data-option-id]');
            const axis = choice?.closest('[data-option-axis]');
            if (!axis || choice === hovered) return;
            hovered = choice;
            const value = [axis.dataset.optionAxis, Number(choice.dataset.optionId)];
            run((api) => api.preview(...value));
        });
        picker.addEventListener('pointerout', (event) => {
            if (event.pointerType !== 'mouse' || !hovered) return;
            if (event.relatedTarget?.closest?.('label') === hovered.closest('label')) return;
            hovered = null;
            run((api) => api.endPreview());
        });
        picker.addEventListener('change', (event) => {
            clearError();

            const input = event.target;
            const axis = input.closest('[data-option-axis]');
            const item = input instanceof HTMLSelectElement ? input.selectedOptions[0] : input;
            if (!axis || !item?.hasAttribute('data-option-id')) return;

            const choice = [axis.dataset.optionAxis, Number(item.dataset.optionId)];
            run((api) => api.choose(...choice));
        });

        const start = () => {
            TRIGGERS.forEach((type) => picker.removeEventListener(type, start));
            import('./product-variant-island.js')
                .then(({ mountVariantIsland }) => {
                    island = mountVariantIsland(form, picker, readVariantState(form));
                    for (const action of pending) action(island);
                    pending.length = 0;
                })
                .catch((error) => console.error(error));
        };
        TRIGGERS.forEach((type) => picker.addEventListener(type, start, { passive: true }));
    });
}
