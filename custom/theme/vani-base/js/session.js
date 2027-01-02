import { readVariantState } from './product-variants.js';

/** `AbortSignal.timeout` / `AbortSignal.any` chưa có trên Safari < 16 / < 17.4: tự dựng bằng AbortController. */
function timeoutSignal(ms) {
    if (AbortSignal.timeout) return AbortSignal.timeout(ms);
    const controller = new AbortController();
    setTimeout(() => controller.abort(new DOMException('The operation timed out.', 'TimeoutError')), ms);
    return controller.signal;
}

function anySignal(signals) {
    if (signals.length < 2) return signals[0];
    if (AbortSignal.any) return AbortSignal.any(signals);
    const controller = new AbortController();
    for (const signal of signals) {
        if (signal.aborted) {
            controller.abort(signal.reason);
            break;
        }
        signal.addEventListener('abort', () => controller.abort(signal.reason), { once: true });
    }
    return controller.signal;
}

/**
 * Trang công khai khôi phục từ bộ nhớ trình duyệt đã mở quá lâu thì tải lại: giá, tồn, sale trong HTML có thể đã đổi. Trong
 * hạn này giữ nguyên để nút Back hiện tức thì.
 */
const RESTORED_PAGE_MAX_AGE_MS = 5 * 60 * 1000;

export function createSession({ urls, cartPage, t }) {
    let csrfToken = null;
    /** Phiên đã áp dụng gần nhất: vùng DOM thay sau (`vani:content-updated`) dùng lại để điền phần riêng của khách. */
    let current = null;
    let sessionLoaded;
    const sessionReady = new Promise((resolve) => {
        sessionLoaded = resolve;
    });
    /** Áp dụng phiên (đặt ở `mount`); trước đó chỉ giữ token CSRF. */
    let applyLoaded = (session) => {
        if (session?.csrf_token) csrfToken = session.csrf_token;
    };
    /** Request /_vani/phien đang chạy: mọi nơi cần phiên (mở trang, token CSRF, trang khôi phục) dùng chung một request. */
    let inflight = null;

    /**
     * Lấy phần riêng của khách từ /_vani/phien rồi áp dụng. Dùng chung request đang chạy; lỗi mạng hoặc lỗi server thì thử
     * lại một lần sau 1 giây, vẫn lỗi thì giữ trạng thái đang hiện (không đoán). Phiên có flash "đọc một lần" nên luôn áp
     * dụng kết quả, không gọi riêng chỉ để lấy token.
     */
    function loadSession() {
        if (inflight) return inflight;
        const url = document.documentElement.dataset.vaniSession || urls.session;
        if (!url) return Promise.resolve(null);
        const attempt = () =>
            fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then((response) => {
                if (response.status >= 500) throw new Error(`session ${response.status}`);
                return response.ok ? response.json() : null;
            });
        inflight = attempt()
            .catch(() => new Promise((resolve) => setTimeout(resolve, 1000)).then(attempt))
            .catch(() => null)
            .then((session) => {
                inflight = null;
                if (session) applyLoaded(session);
                return session;
            });
        return inflight;
    }

    /** Token CSRF: có sẵn khi trang không cache; trang cache chờ /_vani/phien (tối đa 3 giây), không có thì tự lấy. */
    async function csrf(refresh = false) {
        if (csrfToken && !refresh) return csrfToken;
        if (!refresh) await Promise.race([sessionReady, new Promise((resolve) => setTimeout(resolve, 3000))]);
        if (!csrfToken || refresh) await loadSession();
        return csrfToken ?? '';
    }

    /**
     * Gọi route web hoặc Storefront API cùng nguồn — mọi request của theme và plugin đi qua đây (`window.vani.request`).
     * Tự gắn `X-Vani-Locale` (ngôn ngữ trang), `X-CSRF-TOKEN` cho request ghi (hết phiên 419 → lấy token mới, thử lại một
     * lần). GET: `data` (object hoặc URLSearchParams) thành query string; ghi: FormData giữ nguyên, còn lại gửi JSON.
     *
     * Tuỳ chọn: `as` 'json' (mặc định, trả object) | 'text' (trả chuỗi, vd. HTML) · `signal` (huỷ) · `timeout` (ms) ·
     * `headers` (thêm/đè, vd. `Accept`) · `keepalive` · `redirect` · `csrf: false` (endpoint không cần token, vd. beacon).
     * Lỗi HTTP: Error có `status`, `errors` (theo trường), `code`. Huỷ/hết giờ: lỗi của `fetch` (AbortError/TimeoutError).
     */
    async function request(method, url, data = null, options = {}) {
        const { as = 'json', signal, timeout, headers: extra = {}, keepalive = false, redirect = 'follow', csrf: withCsrf = true } = options;
        const headers = { Accept: as === 'json' ? 'application/json' : 'text/html', 'X-Vani-Locale': document.documentElement.lang || '' };
        if (as === 'json') {
            headers['X-Requested-With'] = 'XMLHttpRequest';
            if (cartPage) headers['X-Vani-Cart-View'] = 'page';
        }
        let body;
        if (method === 'GET') {
            const query = data === null ? '' : String(data instanceof URLSearchParams ? data : new URLSearchParams(data));
            if (query) url += (url.includes('?') ? '&' : '?') + query;
        } else {
            if (withCsrf) headers['X-CSRF-TOKEN'] = await csrf();
            if (data instanceof FormData) {
                body = data;
            } else {
                headers['Content-Type'] = 'application/json';
                body = JSON.stringify(data ?? {});
            }
        }
        const signals = [signal, timeout ? timeoutSignal(timeout) : null].filter(Boolean);
        const response = await fetch(url, {
            method,
            headers: { ...headers, ...extra },
            body,
            credentials: 'same-origin',
            keepalive,
            redirect,
            signal: anySignal(signals),
        });
        // Phiên hết hạn (419): lấy token mới, thử lại một lần.
        if (response.status === 419 && withCsrf && !options.retried) {
            await csrf(true);
            return request(method, url, method === 'GET' ? null : data, { ...options, retried: true });
        }
        const isJson = (response.headers.get('Content-Type') || '').includes('json');
        if (!response.ok) {
            const json = isJson ? await response.json().catch(() => ({})) : {};
            const error = new Error(json.message || json.error?.message || t('request_failed'));
            error.status = response.status;
            error.errors = json.errors || {};
            error.code = json.error?.code ?? null;
            throw error;
        }
        if (as !== 'json') return response.text();
        const json = await response.json().catch(() => ({}));
        if (json.csrf_token) csrfToken = json.csrf_token;
        return json;
    }

    const auth = {
        login: (email, password, remember = false) => request('POST', urls.login_authenticate, { email, password, remember }),
        logout: () => request('POST', urls.logout),
    };

    /**
     * Phần riêng của khách (storefront §5): không CDN thì layout nhúng sẵn `script[data-vani-session-state]`; trang cache CDN
     * lấy từ /_vani/phien (thêm flash + cart_change). Cùng một hàm áp dụng → hai chế độ hiển thị như nhau.
     */
    function applySession(session, updateCartCount, dispatchCartChange, notify) {
        if (!session) return;
        // Cho plugin (0.3.76): đọc `window.vaniSession` hoặc nghe `vani:session` — signed_in, csrf_token, cart…
        window.vaniSession = session;
        if (session.csrf_token) csrfToken = session.csrf_token;
        sessionLoaded(session);
        document.dispatchEvent(new CustomEvent('vani:session', { detail: session }));
        dispatchCartChange(session.cart_change, session.cart_changes);
        document.querySelectorAll('[data-vani-account]').forEach((account) => {
            account.setAttribute('aria-label', session.account.label);
            account.setAttribute('title', session.account.label);
            const label = account.querySelector('[data-vani-account-label]');
            if (label) label.textContent = session.account.label;
            account.setAttribute('href', session.account.url);
            if (session.signed_in) {
                account.removeAttribute('data-vani-account-login-open');
                account.removeAttribute('data-vani-drawer-open');
                account.removeAttribute('aria-haspopup');
                account.removeAttribute('aria-controls');
            } else {
                account.setAttribute('data-vani-account-login-open', '');
                account.setAttribute('data-vani-drawer-open', 'vani-account-login');
                account.setAttribute('aria-haspopup', 'dialog');
                account.setAttribute('aria-controls', 'vani-account-login');
            }
        });
        // Luôn áp dụng (kể cả 0): trang khôi phục từ bộ nhớ trình duyệt có thể đang hiện số món cũ.
        updateCartCount(session.cart?.count ?? 0);
        if (session.flash?.status) notify(session.flash.status, 'success');
        current = session;
        const memberPrice = session.signed_in ? document.querySelector('[data-vani-member-price]') : null;
        const variants = memberPrice ? readVariantState(document.querySelector('[data-variant-form]'))?.variants : null;
        const variantIds = memberPrice
            ? (variants?.map(({ id }) => id) ?? [...document.querySelectorAll('input[name="variant_id"]')].map((input) => input.value).filter(Boolean))
            : [];
        fillCustomerPrices(document, memberPrice, variantIds);
        Object.entries(session.flash?.errors || {}).forEach(([field, message]) => {
            if (!message) return;
            // Trang có chỗ báo lỗi của đúng trường thì hiện tại chỗ; không có thì toast.
            const target = document.querySelector(`[data-vani-error-for="${field}"]`);
            if (target) {
                target.textContent = message;
                target.hidden = false;
            } else {
                notify(message, 'error');
            }
        });
    }

    /**
     * Gộp giá ẩn theo sản phẩm và giá thành viên theo biến thể vào một Storefront API request.
     * Vùng DOM thay sau vẫn có thể gọi riêng qua `vani:content-updated`.
     */
    function fillCustomerPrices(root, memberPrice = null, variantIds = []) {
        const session = current;
        if (!session?.signed_in || !session.prices_url || !(root instanceof Element || root instanceof Document)) return;
        const hiddenPrices = [...root.querySelectorAll('[data-vani-price-for]:not([data-vani-price-loading])')];
        const memberVariantIds = memberPrice && variantIds.length && !memberPrice.hasAttribute('data-vani-member-price-loading')
            ? [...new Set(variantIds)]
            : [];
        if (!hiddenPrices.length && !memberVariantIds.length) return;

        hiddenPrices.forEach((el) => el.setAttribute('data-vani-price-loading', ''));
        if (memberVariantIds.length) memberPrice.setAttribute('data-vani-member-price-loading', '');

        const query = new URLSearchParams();
        [...new Set(hiddenPrices.map((el) => el.dataset.vaniPriceFor).filter(Boolean))]
            .forEach((id) => query.append('product_ids[]', id));
        memberVariantIds.forEach((id) => query.append('variant_ids[]', id));
        // Storefront API bằng phiên cùng nguồn (ADR-044): trình duyệt gửi Sec-Fetch-Site: same-origin.
        request('GET', session.prices_url, query)
            .then((json) => {
                const data = json?.data;
                hiddenPrices.forEach((el) => {
                    const price = data?.products?.[el.dataset.vaniPriceFor];
                    el.removeAttribute('data-vani-price-loading');
                    if (!price) return;
                    const span = document.createElement('span');
                    span.className = 'font-semibold text-primary';
                    span.textContent = price.max.amount !== price.min.amount ? `${price.min.formatted} – ${price.max.formatted}` : price.min.formatted;
                    el.replaceWith(span);
                });
                if (memberVariantIds.length) {
                    memberPrice.removeAttribute('data-vani-member-price-loading');
                    const prices = Object.values(data?.prices || {});
                    if (!prices.length) return;
                    const lowest = prices.reduce((min, price) => (price.amount < min.amount ? price : min));
                    const label = t(prices.length < memberVariantIds.length ? 'member_price_from' : 'member_price', { group: data.group ?? t('member'), price: '' }).trim();
                    const price = document.createElement('span');
                    price.className = 'font-semibold text-primary';
                    price.textContent = lowest.formatted;
                    memberPrice.replaceChildren(document.createTextNode(`${label} `), price);
                    memberPrice.hidden = false;
                }
            })
            .catch(() => {
                hiddenPrices.forEach((el) => el.removeAttribute('data-vani-price-loading'));
                memberPrice?.removeAttribute('data-vani-member-price-loading');
            });
    }

    function mount({ updateCartCount, dispatchCartChange, notify }) {
        document.addEventListener('vani:content-updated', (event) => fillCustomerPrices(event.detail?.element));
        const apply = (session) => applySession(session, updateCartCount, dispatchCartChange, notify);
        applyLoaded = apply;
        const openedAt = Date.now();
        // Back/forward cache: trang hiện lại nguyên trạng cũ (số món, tài khoản) → lấy lại phiên; đăng nhập/đăng xuất ở nơi
        // khác thì tải lại trang (giá, nội dung theo khách đã điền không còn đúng).
        window.addEventListener('pageshow', (event) => {
            if (!event.persisted) return;
            if (document.documentElement.dataset.vaniSession && Date.now() - openedAt > RESTORED_PAGE_MAX_AGE_MS) {
                window.location.reload();
                return;
            }
            const signedIn = current?.signed_in ?? null;
            loadSession().then((session) => {
                if (session && signedIn !== null && session.signed_in !== signedIn) window.location.reload();
            });
        });
        const inlineSession = document.querySelector('script[data-vani-session-state]');
        if (inlineSession) {
            try {
                apply(JSON.parse(inlineSession.textContent || 'null'));
            } catch {
                // dữ liệu hỏng: bỏ qua
            }
        }

        if (document.documentElement.dataset.vaniSession) loadSession();
    }

    function mountLoginForm(firstError) {
        // Đăng nhập email + mật khẩu không tải lại trang: thành công → về trang trước đó (hoặc tài khoản).
        document.querySelectorAll('form[data-vani-login]').forEach((loginForm) => {
            const errorBox = loginForm.querySelector('[data-vani-form-error]');
            loginForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                if (errorBox) errorBox.hidden = true;
                const data = new FormData(loginForm);
                try {
                    const result = await auth.login(String(data.get('email') ?? ''), String(data.get('password') ?? ''), data.has('remember'));
                    window.location.href = result.redirect;
                } catch (error) {
                    if (errorBox) {
                        errorBox.textContent = firstError(error, 'business') || firstError(error, 'email') || firstError(error, 'password');
                        errorBox.hidden = !errorBox.textContent;
                    }
                }
            });
        });
    }

    return { request, auth, mount, mountLoginForm };
}
