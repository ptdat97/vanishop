// vani.back-in-stock — form chờ hàng trên trang sản phẩm, nút huỷ trong tài khoản và trang huỷ từ link trong tin (đặc tả §3.2).
(function () {
    const request = window.vani?.request ?? (() => Promise.reject(new Error('window.vani.request')));

    const mountProduct = (box) => {
        const soldOut = JSON.parse(box.dataset.vaniBackInStock || '{}');
        const purchase = document.querySelector('form[data-variant-form]');
        const form = box.querySelector('[data-bis-form]');
        const title = box.querySelector('[data-bis-title]');
        const done = box.querySelector('[data-bis-done]');
        const error = box.querySelector('[data-bis-error]');
        const submit = form.querySelector('[type="submit"]');
        const text = (key, label) => (label ? box.dataset[`${key}Variant`].replace('__V__', label) : box.dataset[key]);
        let variantId = '';
        let prefilled = false;

        // Khách đăng nhập: điền sẵn liên hệ của tài khoản vào ô còn trống. Chỉ hỏi khi form thật sự hiện.
        const prefill = () => {
            if (prefilled || box.hidden || !window.vaniSession?.signed_in) return;
            prefilled = true;
            request('GET', box.dataset.profileUrl).then(({ data }) => {
                for (const name of ['email', 'phone']) {
                    const input = form.elements.namedItem(name);
                    if (input && !input.value && data?.[name]) input.value = data[name];
                }
            }, () => {});
        };
        const show = () => {
            const selected = String(purchase?.elements.namedItem('variant_id')?.value ?? '');
            if (selected === variantId) return;
            variantId = selected;
            box.hidden = !Object.hasOwn(soldOut, variantId);
            title.textContent = text('title', soldOut[variantId]);
            form.hidden = false;
            done.textContent = '';
            error.hidden = true;
            prefill();
        };
        purchase?.addEventListener('change', (event) => {
            if (event.target.name === 'variant_id') show();
        });
        document.addEventListener('vani:session', prefill);
        show();

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (submit.disabled) return;
            const sent = variantId;
            const contact = Object.fromEntries([...new FormData(form)].filter(([, value]) => String(value).trim() !== ''));
            submit.disabled = true;
            error.hidden = true;
            try {
                await request('POST', box.dataset.storeUrl, { variant_id: Number(sent), ...contact });
                if (sent !== variantId) return; // khách đã chuyển sang size khác trong lúc chờ
                form.hidden = true;
                done.textContent = text('done', soldOut[sent]);
            } catch (failure) {
                if (sent !== variantId) return;
                error.textContent = failure.code === 'validation.failed' ? box.dataset.invalid : failure.message;
                error.hidden = false;
            } finally {
                submit.disabled = false;
            }
        });
    };

    const mountAccount = (list) => {
        list.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-bis-cancel]');
            if (!button || button.disabled) return;
            button.disabled = true;
            try {
                await request('DELETE', `${list.dataset.vaniBisAccount}/${button.dataset.bisCancel}`);
                button.closest('[data-bis-item]').remove();
                list.querySelector('[data-bis-empty]').hidden = list.querySelector('[data-bis-item]') !== null;
                document.dispatchEvent(new CustomEvent('vani:toast', { detail: { id: 'vani.back-in-stock:cancelled' } }));
            } catch (failure) {
                button.disabled = false;
                window.vani?.toast?.show?.(failure.message, 'error');
            }
        });
    };

    const mountUnsubscribe = (page) => {
        const button = page.querySelector('[data-bis-confirm]');
        const message = page.querySelector('[data-bis-message]');
        button.addEventListener('click', async () => {
            button.disabled = true;
            try {
                await request('POST', page.dataset.vaniBisUnsubscribe, { token: new URLSearchParams(window.location.search).get('token') ?? '' });
                message.textContent = page.dataset.done;
                button.hidden = true;
            } catch (failure) {
                message.textContent = [404, 422].includes(failure.status) ? page.dataset.failed : failure.message;
                button.disabled = false;
            }
        });
    };

    const mounts = { '[data-vani-back-in-stock]': mountProduct, '[data-vani-bis-account]': mountAccount, '[data-vani-bis-unsubscribe]': mountUnsubscribe };
    for (const [selector, mount] of Object.entries(mounts)) {
        document.querySelectorAll(selector).forEach(mount);
    }
})();
