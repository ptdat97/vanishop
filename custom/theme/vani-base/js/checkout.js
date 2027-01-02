import { changedBeforeMount, rememberCountry } from './ship-to.js';

// Entry riêng của trang thanh toán (nạp sau app.js): trang khác không tải.
mountCheckout(window.vani);

/** `toast`: báo đã áp / đổi / bỏ mã giảm giá (câu do server trả kèm vùng tóm tắt); mã bị từ chối nhắc tại chỗ. */
function mountCheckout({ toast }) {
    const form = document.querySelector('form[data-checkout-form]');
    if (!form) return;

    document.querySelector('[data-checkout-errors]')?.focus();
    const status = form.querySelector('[data-checkout-quote-status]');
    const selectors = ['[data-checkout-summary]', '[data-checkout-shipping]', '[data-checkout-payment]', '[data-checkout-bar]', '[data-checkout-summary-toggle]'];
    const panel = form.querySelector('[data-checkout-summary-panel]');

    // Khung tóm tắt là <details> (mở / đóng không cần JS). Link "#checkout-summary" của thanh đáy mở khung; lỗi mã giảm giá
    // (0.5.196): popup mã tự mở (header.js) — mở luôn khung chứa popup. Trình duyệt chưa có ::details-content: máy tính mở sẵn.
    const openSummary = () => panel && (panel.open = true);
    form.addEventListener('click', (event) => {
        if (event.target.closest('a[href="#checkout-summary"]')) openSummary();
    });
    if (form.querySelector('dialog[data-vani-modal-autoopen]')) openSummary();
    if (!CSS.supports('selector(::details-content)')) {
        const wide = matchMedia('(width >= 1024px)');
        if (wide.matches) openSummary();
        wide.addEventListener('change', () => wide.matches && openSummary());
    }
    const city = form.querySelector('[data-city-select]');
    mountFieldErrors(form);
    mountConditionalFields(form);
    let pending = null;
    let placing = false;

    function syncBusyState() {
        const summary = form.querySelector('[data-checkout-summary]');
        if (pending) summary?.setAttribute('aria-busy', 'true');
        else summary?.removeAttribute('aria-busy');
        form.querySelectorAll('[data-checkout-submit]').forEach((button) => {
            if (pending || placing || city?.getAttribute('aria-busy') === 'true') button.setAttribute('aria-disabled', 'true');
            else button.removeAttribute('aria-disabled');
        });
    }

    /**
     * Tính lại báo giá rồi thay vùng tóm tắt / giao hàng / thanh toán / thanh đáy bằng HTML server vừa render.
     * `voucherButton`: nút "Áp dụng" / "Bỏ mã" trong popup mã — đổi mã của giỏ (header `voucher`), không tải lại trang;
     * lỗi mạng thì gửi form thường. Không có: chỉ tính lại (mã đang gõ chưa áp).
     */
    async function requote(prepare = null, voucherButton = null) {
        pending?.abort();
        const request = new AbortController();
        pending = request;
        syncBusyState();
        if (status) {
            status.classList.add('sr-only');
            status.textContent = status.dataset.updating;
        }

        try {
            if (prepare) await prepare();
            if (request.signal.aborted) return;
            const data = voucherButton ? new FormData(form, voucherButton) : new FormData(form);
            data.set('action', 'quote');
            if (!voucherButton) data.delete('voucher_code');
            const html = await window.vani.request('POST', form.getAttribute('action'), data, {
                as: 'text',
                redirect: 'error',
                headers: { 'X-Vani-Checkout-View': voucherButton ? 'voucher' : 'quote' },
                signal: request.signal,
            });
            const page = new DOMParser().parseFromString(html, 'text/html');
            if (request.signal.aborted) return;
            // Tổng tiền và phiên bản giỏ khách đang thấy: gửi kèm khi đặt hàng.
            const seen = ['expected_total', 'cart_version'].map((name) => [form.querySelector(`input[name="${name}"]`), page.querySelector(`input[name="${name}"]`)]);
            const replacements = selectors.map((selector) => [form.querySelector(selector), page.querySelector(selector)]);
            if (seen.some(([current, fresh]) => !current || !fresh) || replacements.some(([current, fresh]) => current && !fresh)) throw new Error('Missing checkout quote');

            if (voucherButton) {
                // Popup mã nằm trong vùng tóm tắt sắp thay: đóng trước; trường "đổi mã" (ví mã của plugin) đã dùng xong.
                form.querySelector('dialog[data-voucher-dialog][open]')?.close();
                form.querySelectorAll('input[name="voucher_replace"]').forEach((input) => input.remove());
            }
            const focused = document.activeElement;
            // Áp / bỏ mã xong thì ô mã trống như sau khi gửi form thường; tính lại thì giữ chữ khách đang gõ.
            const voucher = voucherButton ? null : form.querySelector('[name="voucher_code"]');
            for (const [current, fresh] of replacements) {
                if (!current) continue;
                const replacement = document.importNode(fresh, true);
                const restoreFocus = current.contains(focused);
                const nextVoucher = replacement.querySelector('[name="voucher_code"]');
                if (voucher && nextVoucher) nextVoucher.value = voucher.value;
                current.replaceWith(replacement);
                if (restoreFocus && focused.matches('input[type="radio"]')) {
                    const choice = [...replacement.querySelectorAll('input[type="radio"]')].find((input) => input.value === focused.value);
                    (choice ?? replacement).focus({ preventScroll: true });
                } else if (restoreFocus && focused.id) {
                    document.getElementById(focused.id)?.focus({ preventScroll: true });
                } else if (restoreFocus) {
                    replacement.querySelector('[data-checkout-submit], a[href="#checkout-summary"]')?.focus({ preventScroll: true });
                }
            }
            if (voucherButton) form.querySelector('[data-voucher-trigger]')?.focus({ preventScroll: true });
            for (const [current, fresh] of seen) current.value = fresh.value;
            if (status) status.textContent = status.dataset.updated;
            document.dispatchEvent(new CustomEvent('vani:content-updated', { detail: { element: form } }));
            const voucherMessage = page.querySelector('[data-voucher-message]')?.dataset.voucherMessage;
            if (voucherMessage) toast.show(voucherMessage, 'success');
        } catch {
            if (!request.signal.aborted && voucherButton?.isConnected) {
                // Không áp được qua JS (mạng, lỗi kiểm tra) → gửi form thường như khi không có JS.
                form.dataset.vaniNativeSubmit = '';
                form.requestSubmit(voucherButton);
            } else if (!request.signal.aborted && status) {
                status.textContent = status.dataset.failed;
                status.classList.remove('sr-only');
            }
        } finally {
            if (pending === request) {
                pending = null;
                syncBusyState();
            }
        }
    }

    // "Áp dụng" / "Bỏ mã" trong popup mã (cả nút "Dùng" của ví mã plugin, bấm "Áp dụng" hộ): đổi mã tại chỗ.
    form.addEventListener('submit', (event) => {
        if ('vaniNativeSubmit' in form.dataset) {
            delete form.dataset.vaniNativeSubmit;
            return;
        }
        if (event.defaultPrevented || !event.submitter?.matches('button[name="action"][value="quote"], button[name="voucher_remove"]')) return;
        event.preventDefault();
        void requote(null, event.submitter);
    });
    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented || !event.submitter?.matches('[data-checkout-submit]')) return;
        if (event.submitter.getAttribute('aria-disabled') === 'true' || showMissingFields(form)) {
            event.preventDefault();
            return;
        }
        placing = true;
        syncBusyState();
    });
    window.addEventListener('pageshow', () => {
        placing = false;
        syncBusyState();
    });
    city?.addEventListener('vani:cities-state', syncBusyState);
    // Đổi nước giao: gửi form như nút "Áp dụng" để trang dựng lại theo thị trường của nước đó, giữ thông tin liên hệ đã gõ.
    const country = form.querySelector('[data-checkout-country]');
    const changeCountry = () => {
        rememberCountry(country.dataset.checkoutCountry, country.value);
        const action = Object.assign(document.createElement('input'), { type: 'hidden', name: 'action', value: 'quote' });
        form.append(action);
        form.submit();
        action.remove(); // khách bấm Quay lại thì form không còn ở chế độ tính lại
    };
    country?.addEventListener('change', changeCountry);
    if (country && changedBeforeMount(country)) changeCountry();
    form.addEventListener('change', (event) => {
        if (event.target.matches('[data-city-select], input[name="shipping_address[postal_code]"], input[name="contact[phone]"], input[name="shipping_method"], input[name="payment_method"]')) {
            void requote();
        } else if (event.target.matches('[data-region-select]') && pending) {
            pending.abort();
            pending = null;
            syncBusyState();
            if (status) status.textContent = '';
        }
    });

    const saved = form.querySelector('[data-checkout-saved-address]');
    if (!saved) return;

    form.querySelector('[data-checkout-saved-address-wrap]').hidden = false;
    saved.addEventListener('change', () => {
        const option = saved.selectedOptions[0];
        if (!option?.dataset.fields) return;
        void requote(async () => {
            const fields = JSON.parse(option.dataset.fields);
            ['contact.full_name', 'contact.phone', 'shipping_address.street_line', 'shipping_address.city', 'shipping_address.region', 'shipping_address.postal_code'].forEach((key) => {
                const input = form.elements.namedItem(key.replace(/^(\w+)\.(\w+)$/, '$1[$2]'));
                // Vùng, mã bưu chính không phải địa chỉ nào cũng có: xoá giá trị của địa chỉ trước.
                if (input && (fields[key] !== undefined || /region|postal_code/.test(key))) input.value = fields[key] ?? '';
            });
            const region = form.querySelector('[data-region-select]');
            if (region && fields['shipping_address.region_code']) {
                region.value = fields['shipping_address.region_code'];
                await region.vaniLoadCities?.(fields['shipping_address.city_code'] ?? '');
            }
            form.querySelectorAll('[aria-invalid="true"]').forEach(clearFieldError);
        });
    });
}

/** Ô bắt buộc mang câu báo ở `data-required` (cùng câu server trả). Khách sửa ô nào thì lỗi của ô đó tắt, kể cả lỗi server in sẵn. */
function mountFieldErrors(form) {
    for (const type of ['input', 'change']) {
        form.addEventListener(type, ({ target }) => target.matches('[aria-invalid="true"]') && clearFieldError(target));
    }
}

/** Trường của plugin chỉ hiện khi khách tích ô có id ở `data-show-when`; bỏ tích thì ẩn và tắt lỗi, chữ đã gõ vẫn giữ. */
function mountConditionalFields(form) {
    const fields = [...form.querySelectorAll('[data-show-when]')];
    if (!fields.length) return;
    const sync = () => {
        for (const field of fields) {
            field.hidden = !document.getElementById(field.dataset.showWhen)?.checked;
            if (field.hidden) field.querySelectorAll('[aria-invalid="true"]').forEach(clearFieldError);
        }
    };
    form.addEventListener('change', (event) => event.target.matches('[type="checkbox"]') && sync());
    // Trình duyệt có thể khôi phục ô tích khi khách bấm Quay lại.
    window.addEventListener('pageshow', sync);
    sync();
}

/** Còn ô bắt buộc trống: báo tại từng ô, đưa khách tới ô đầu tiên, không gửi form. Trả true khi đã chặn. */
function showMissingFields(form) {
    const missing = [...form.querySelectorAll('[data-required]')].filter((input) => input.value.trim() === '' && !input.closest('[hidden]'));
    for (const input of missing) {
        let error = document.getElementById(`${input.id}-error`);
        if (!error) {
            error = Object.assign(document.createElement('p'), { id: `${input.id}-error`, className: 'vani-field-error' });
            input.parentElement.append(error);
        }
        error.textContent = input.dataset.required;
        input.setAttribute('aria-invalid', 'true');
        const described = new Set((input.getAttribute('aria-describedby') ?? '').split(' ').filter(Boolean)).add(error.id);
        input.setAttribute('aria-describedby', [...described].join(' '));
    }
    missing[0]?.focus({ preventScroll: true });
    missing[0]?.scrollIntoView({ block: 'center' });
    return missing.length > 0;
}

function clearFieldError(input) {
    if (input.value.trim() === '' && !input.closest('[hidden]')) return;
    const id = `${input.id}-error`;
    input.removeAttribute('aria-invalid');
    const described = (input.getAttribute('aria-describedby') ?? '').split(' ').filter((item) => item && item !== id);
    if (described.length) input.setAttribute('aria-describedby', described.join(' '));
    else input.removeAttribute('aria-describedby');
    document.getElementById(id)?.remove();
    // Tóm tắt lỗi đầu trang: bỏ dòng đã sửa, hết dòng thì bỏ cả khung.
    const summary = document.querySelector('[data-checkout-errors]');
    summary?.querySelector(`a[href="#${input.id}"]`)?.closest('li').remove();
    if (summary && !summary.querySelector('li')) summary.remove();
}
