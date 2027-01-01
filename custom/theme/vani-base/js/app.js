import { createCart, dispatchCartChange, dispatchInlineCartChange, updateCartCount } from './cart.js';
import { ChevronLeft, createIcons, Handbag, Heart, House, LayoutGrid, Menu, Search, Sparkles, UserRound } from 'lucide';
import { listing, mountListingNavigation } from './listing.js';
import { mountAccountMenu, mountDialogs, mountFooterSections, mountMainMenu, mountSearchSuggestions } from './header.js';
import { createSession } from './session.js';
import { mountProduct } from './product.js';
import { mountProductCards } from './product-card.js';
import { mountRails } from './rail.js';
import { mountCarousels } from './carousel.js';
import { mountVariantPickers } from './product-variants.js';
import { mountQuantitySteppers } from './quantity.js';
import { createToast, mountDeclaredToasts, mountPageToasts, pageToast, removeWithAnimation } from './toast.js';
/* Basecoat (chỉ JS, không CSS): lõi trước rồi tới component; tự gắn vào phần tử có lớp móc, kể cả HTML dựng lại sau. */
import 'basecoat-css/basecoat';
import 'basecoat-css/navigation-menu';

// Lõi Basecoat khởi tạo ở DOMContentLoaded; nếu bundle chạy sau đó thì tự khởi tạo.
if (document.readyState !== 'loading') {
    window.basecoat.initAll();
    window.basecoat.start();
}

mountAccountMenu();
mountMainMenu();
mountFooterSections();
// Chỉ cửa hàng có hơn một thị trường mới có ô "Giao đến".
if (document.querySelector('[data-vani-ship-to]')) import('./ship-to.js').then(({ mountShipTo }) => mountShipTo());
if (document.querySelector('[data-vani-resend]')) import('./resend-code.js').then(({ mountResendCode }) => mountResendCode());
if (document.querySelector('[data-address-country]')) import('./address-form.js').then(({ mountAddressForm }) => mountAddressForm());

/*
 * Đảo tương tác của vani-base (ADR-025): HTML render sẵn ở server (SEO, hiển thị nhanh), JS gắn tương tác.
 * Thư viện giao diện (PhotoSwipe) chỉ tải khi trang cần (loadVendor bên dưới).
 * Dữ liệu đọc từ data-* đã render sẵn ở server.
 */
createIcons({ icons: { ChevronLeft, Handbag, Heart, House, LayoutGrid, Menu, Search, Sparkles, UserRound } });
document.documentElement.classList.add('js');

// Chuỗi giao diện đã dịch theo ngôn ngữ trang (layout xuất JSON `data-vani-i18n`, khoá = id ổn định).
const i18n = (() => {
    try {
        return JSON.parse(document.querySelector('script[data-vani-i18n]')?.textContent ?? '{}');
    } catch {
        return {};
    }
})();
const t = (key, replace = {}) => Object.entries(replace).reduce((text, [name, value]) => text.replace(`:${name}`, value), i18n[key] ?? key);

/*
 * ── window.vani (0.3.93): API cho frontend nạp dữ liệu không tải lại trang ─────────────────────────────────────────────
 * Gọi chính các route web của storefront với `Accept: application/json` (cùng phiên, validation, throttle như form). URL theo ngôn ngữ trang lấy từ `script[data-vani-urls]`. Lỗi: Error có `status`, `errors` (theo trường),
 * `code`. Theme con / plugin dùng lại:
 *   vani.cart.get() · add(variantId, quantity, options) · addItems([{variant_id, quantity}]) · update(lineId, quantity) · remove(lineId) · select(lineIds)
 *   vani.cart.applyVoucher(code, replace?) · removeVoucher(code?) · open(state?) · close()   (0.5.194: tối đa một mã mỗi loại)
 *   vani.auth.login(email, password, remember = false) · logout()
 *   vani.search.suggest(q) · listing(url)        vani.request(method, url, data, { as, signal, timeout, headers, keepalive, redirect, csrf })
 *   vani.toast.show(message, type, duration) · queue(…) · dismiss()   (0.5.241: giữa màn hình, message là chữ thuần — toast.js)
 *     Toast plugin khai báo bằng storefrontToast(): phát sự kiện `vani:toast` { id, params }.
 * Sự kiện: `vani:session` (có thể nhiều lần), `vani:cart` (detail = trạng thái giỏ), `vani:cart-updated` (mỗi thay đổi đúng một
 * lần, 0.3.43), `vani:content-updated` (đã thay HTML, detail.element). Hợp đồng đầy đủ: docs/14-storefront/storefront.md §5.
 */
const urls = (() => {
    try {
        return JSON.parse(document.querySelector('script[data-vani-urls]')?.textContent ?? '{}');
    } catch {
        return {};
    }
})();
// Trang giỏ đầy đủ (0.3.94): JSON trả thêm `page_html` để thay vùng này.
const cartPage = document.querySelector('[data-vani-cart-page]');
const session = createSession({ urls, cartPage, t });
const { request, auth } = session;

const firstError = (error, field) => (error.errors?.[field] || [])[0] || error.message;

mountDialogs();

const toast = createToast();
const { cart, mountCartPage, mountMiniCart, mountProductCart } = createCart({ urls, request, cartPage, firstError, toast });

const search = {
    suggest: (query) => request('GET', urls.search_suggestions, { q: query }).then((json) => json.data ?? null, () => null),
    listing,
};

window.vani = { request, cart, auth, search, urls, toast };

/**
 * Thư viện giao diện cài qua npm, tách chunk riêng bằng import() động để chỉ tải khi cần. Theme con và plugin dùng chung:
 * `window.vaniLoadVendor('photoswipe' | 'motion')` → Promise thư viện tương ứng.
 * Motion cung cấp `animate`, `inView`, `scroll` cho animation DOM; ví dụ: `const { animate } = await vaniLoadVendor('motion')`.
 */
const VENDORS = {
    photoswipe: () => Promise.all([import('photoswipe/lightbox'), import('photoswipe/style.css')]).then(([module]) => module.default),
    motion: () => import('motion'),
};
const vendorPromises = {};
function loadVendor(name) {
    if (!VENDORS[name]) return Promise.reject(new Error(`Thư viện không có: ${name}`));
    vendorPromises[name] ??= VENDORS[name]();
    return vendorPromises[name];
}
window.vaniLoadVendor = loadVendor;

/*
 * Hiệu ứng hiện dần khi cuộn tới: `[data-vani-motion="rise|fade"]`, nhóm so le `[data-vani-motion-stagger]` >
 * `[data-vani-motion-item]`. Chỉ CSS transition + IntersectionObserver (không tải thư viện Motion — ~60 KB gzip — cho
 * mọi trang danh sách). Phần tử đã nằm trong màn hình đầu lúc tải trang hiện ngay, không chờ hiệu ứng (ảnh LCP không bị
 * ẩn). Nội dung chèn sau (`vani:content-updated`) vẫn có hiệu ứng.
 */
const motionElementSelector = '[data-vani-motion]';
const motionStaggerSelector = '[data-vani-motion-stagger]';
const motionItemSelector = '[data-vani-motion-item]';
const motionPendingAttribute = 'data-vani-motion-pending';
if (
    document.querySelector(`${motionElementSelector}, ${motionStaggerSelector}`) &&
    !window.matchMedia('(prefers-reduced-motion: reduce)').matches &&
    'IntersectionObserver' in window
) {
    const observed = new WeakSet();
    const staggered = new WeakSet();
    // Phần tử có lúc tải trang, chưa biết nằm trong hay dưới màn hình đầu: lần báo đầu của observer quyết định, không tự đo
    // vị trí (đo xen với ghi thuộc tính buộc trình duyệt tính lại layout cho từng thẻ).
    const unmeasured = new WeakSet();
    // Mỗi phần tử theo dõi riêng; các mục so le hiện cùng một lượt (cùng hàng) lệch nhau 45 ms.
    const observer = new IntersectionObserver((entries) => {
        const revealing = [];
        entries.forEach(({ target, isIntersecting, boundingClientRect }) => {
            const first = unmeasured.delete(target);
            if (isIntersecting || (first && boundingClientRect.bottom < 0)) {
                observer.unobserve(target);
                if (target.hasAttribute(motionPendingAttribute)) revealing.push(target);
            } else if (first) {
                target.setAttribute(motionPendingAttribute, '');
            }
        });
        if (!revealing.length) return;
        requestAnimationFrame(() => {
            let order = 0;
            revealing.forEach((element) => {
                const delay = staggered.has(element) ? Math.min(order++, 6) * 45 : 0;
                element.style.setProperty('--vani-motion-delay', `${delay}ms`);
                element.removeAttribute(motionPendingAttribute);
            });
        });
    });
    const watch = (element, initial) => {
        if (observed.has(element)) return;
        observed.add(element);
        if (initial) unmeasured.add(element);
        else element.setAttribute(motionPendingAttribute, '');
        observer.observe(element);
    };

    const observeMotionTargets = (root, initial) => {
        const findTargets = (selector) => {
            const targets = [...root.querySelectorAll(selector)];
            if (root instanceof Element && root.matches(selector)) {
                targets.unshift(root);
            }
            return targets;
        };

        findTargets(motionStaggerSelector).forEach((group) => {
            [...group.querySelectorAll(motionItemSelector)]
                .filter((item) => item.closest(motionStaggerSelector) === group)
                .forEach((item) => {
                    staggered.add(item);
                    watch(item, initial);
                });
        });

        findTargets(motionElementSelector).forEach((target) => {
            if (staggered.has(target) || target.parentElement?.closest(motionElementSelector)) return;
            watch(target, initial);
        });
    };

    document.documentElement.classList.add('vani-motion-ready');
    observeMotionTargets(document, true);
    document.addEventListener('vani:content-updated', (event) => {
        if (event.detail?.element instanceof Element) {
            observeMotionTargets(event.detail.element, false);
        }
    });
}

/**
 * Ảnh phóng to chung: vùng `[data-vani-lightbox]` chứa các `<a href=ảnh-lớn data-pswp-width data-pswp-height>`.
 * Thư viện tải ở lần bấm đầu; tải lỗi thì liên kết mở ảnh lớn. `children`: chọn liên kết thuộc lightbox (gallery sản phẩm bỏ slide đang ẩn).
 */
function mountLightbox(PhotoSwipeLightbox, gallery, onChange, PhotoSwipe = null, children = 'a[data-pswp-width]') {
    const lightbox = new PhotoSwipeLightbox({
        gallery,
        children,
        pswpModule: PhotoSwipe ?? (() => import('photoswipe')),
        bgOpacity: 0.95,
        showHideAnimationType: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'none' : 'zoom',
        closeTitle: t('lightbox_close'),
        zoomTitle: t('lightbox_zoom'),
        arrowPrevTitle: t('lightbox_prev'),
        arrowNextTitle: t('lightbox_next'),
        errorMsg: t('lightbox_error'),
    });
    if (onChange) lightbox.on('change', () => onChange(lightbox.pswp.currIndex));
    lightbox.init();
    return lightbox;
}

// Nghe ở document để vùng chèn sau (vd. đánh giá xem thêm) cũng mở được. Sau lần mở đầu, lightbox của vùng tự nhận các lần bấm sau.
const mountedLightboxes = new WeakSet();
let loadingLightbox = false;
document.addEventListener('click', async (event) => {
    const link = event.target.closest?.('[data-vani-lightbox] a[data-pswp-width]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const gallery = link.closest('[data-vani-lightbox]');
    if (mountedLightboxes.has(gallery)) return;
    event.preventDefault();
    if (loadingLightbox) return;
    loadingLightbox = true;
    try {
        const [PhotoSwipeLightbox, { default: PhotoSwipe }] = await Promise.all([loadVendor('photoswipe'), import('photoswipe')]);
        const lightbox = mountLightbox(PhotoSwipeLightbox, gallery, null, PhotoSwipe);
        mountedLightboxes.add(gallery);
        const pointer = event.clientX || event.clientY ? { x: event.clientX, y: event.clientY } : null;
        lightbox.loadAndOpen([...gallery.querySelectorAll('a[data-pswp-width]')].indexOf(link), { gallery }, pointer);
    } catch {
        window.location.assign(link.href);
    } finally {
        loadingLightbox = false;
    }
});

mountProduct({ loadVendor, mountLightbox });
mountVariantPickers();
mountQuantitySteppers();
mountRails();
document.addEventListener('vani:content-updated', (event) => mountRails(event.detail?.element));
mountCarousels();
mountProductCards({ request, mountVariantPickers, mountProductCart });

mountCartPage();

/** Chữ thường, bỏ dấu tiếng Việt (đ → d) — so khớp "phuong ben thanh" với "Phường Bến Thành". */
const LETTER_D_STROKE = new RegExp(String.fromCharCode(0x111), 'gi'); // đ/Đ
const foldVietnamese = (text) => text.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(LETTER_D_STROKE, 'd').toLowerCase().trim();

/** Ô tìm cấp địa giới dưới vùng (`[data-city-filter]`, vd. phường/xã) lọc danh sách đang có của select; hiện khi danh sách dài. */
function mountCityFilter(filter, city) {
    let all = [];
    const remember = () => {
        all = [...city.options].filter((option) => option.value !== '').map((option) => ({ value: option.value, label: option.textContent, key: foldVietnamese(option.textContent) }));
        filter.value = '';
        filter.hidden = all.length < 15;
    };
    filter.addEventListener('input', () => {
        const query = foldVietnamese(filter.value);
        const selected = city.value;
        const matches = all.filter((item) => item.key.includes(query));
        const current = all.find((item) => item.value === selected);
        const options = current && !matches.includes(current) && matches.length !== 1 ? [current, ...matches] : matches;
        city.replaceChildren(
            new Option(matches.length ? city.dataset.choose : city.dataset.noMatch, ''),
            ...options.map((item) => new Option(item.label, item.value, false, item.value === selected)),
        );
        if (matches.length === 1 && matches[0].value !== selected) {
            city.value = matches[0].value;
            city.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
    // Enter trong ô tìm không gửi form.
    filter.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            city.focus();
        }
    });
    remember();
    return remember;
}

// Checkout / sổ địa chỉ: chọn vùng (tỉnh) → tải cấp dưới (phường/xã) từ Storefront API.
document.querySelectorAll('[data-region-select]').forEach((region) => {
    const city = region.form?.querySelector('[data-city-select]');
    if (!city) {
        return;
    }
    const filter = region.form.querySelector('[data-city-filter]');
    const retry = region.form.querySelector('[data-city-retry]');
    const rememberCities = filter ? mountCityFilter(filter, city) : () => {};
    let cityRequest;

    const setLoading = (loading) => {
        city.disabled = loading;
        if (loading) city.setAttribute('aria-busy', 'true');
        else city.removeAttribute('aria-busy');
        if (retry) retry.disabled = loading;
        city.dispatchEvent(new Event('vani:cities-state'));
    };
    region.vaniLoadCities = async (selected = '') => {
        cityRequest?.abort();
        const controller = new AbortController();
        cityRequest = controller;
        if (!region.value) {
            if (retry) retry.hidden = true;
            city.replaceChildren(new Option(city.dataset.regionFirst, ''));
            rememberCities();
            setLoading(false);
            return;
        }
        city.replaceChildren(new Option(t('divisions_loading'), ''));
        if (filter) filter.hidden = true;
        setLoading(true);
        try {
            const { data } = await request('GET', `${region.dataset.regionsUrl}/${encodeURIComponent(region.value)}/cities`, null, { signal: controller.signal });
            if (controller.signal.aborted) return;
            city.replaceChildren(new Option(city.dataset.choose, ''), ...data.map((item) => new Option(item.name, item.code, false, item.code === selected)));
            if (retry) retry.hidden = true;
        } catch {
            if (controller.signal.aborted) return;
            city.replaceChildren(new Option(t('divisions_failed'), ''));
            if (retry) retry.hidden = false;
        } finally {
            if (!controller.signal.aborted) {
                rememberCities();
                setLoading(false);
            }
        }
    };
    region.addEventListener('change', () => region.vaniLoadCities());
    // Khách chọn vùng trước khi script chạy (mạng chậm): sự kiện `change` đã qua, danh sách cấp dưới còn của vùng server in ra.
    const rendered = [...region.options].find((option) => option.defaultSelected)?.value ?? '';
    if (region.value !== rendered) region.vaniLoadCities();
    retry?.addEventListener('click', async () => {
        await region.vaniLoadCities();
        if (retry.hidden && !city.disabled) city.focus();
    });
});


// Form cần xác nhận (xoá địa chỉ…).
document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});

dispatchInlineCartChange();

mountSearchSuggestions(t);

mountDeclaredToasts(toast);
// Nút chép (trang đơn: mã đơn, thông tin chuyển khoản): `data-copy` là giá trị, `data-copied` là chữ báo đã chép.
document.addEventListener('click', async ({ target }) => {
    const button = target.closest('[data-copy]');
    if (!button || !button.ariaLabel) return;
    try {
        await navigator.clipboard.writeText(button.dataset.copy);
    } catch {
        return; // trình duyệt không cho ghi bộ nhớ tạm: khách vẫn bôi đen chữ cạnh nút
    }
    const { ariaLabel, textContent } = button;
    button.ariaLabel = null; // tên nút thành "Đã chép" cho trình đọc màn hình
    button.textContent = button.dataset.copied;
    setTimeout(() => Object.assign(button, { ariaLabel, textContent }), 2000);
});
mountPageToasts(toast);

session.mount({ updateCartCount, dispatchCartChange, notify: (text, type) => pageToast(toast, text, type) });

mountMiniCart();

mountProductCart();

session.mountLoginForm(firstError);

mountListingNavigation();

// Lượt xem trang sản phẩm: Core lọc trùng rồi phát ProductViewed cho plugin đếm. Mã người xem là số ngẫu nhiên, đổi sau 24 giờ.
const productView = document.querySelector('[data-vani-product-view]');
if (productView) {
    const body = new FormData();
    body.append('product_id', productView.dataset.vaniProductView);
    const viewer = productViewer();
    if (viewer) body.append('viewer_id', viewer);
    navigator.sendBeacon?.(productView.dataset.url, body);
}

function productViewer() {
    try {
        const key = 'vani.product_viewer';
        const saved = JSON.parse(localStorage.getItem(key) || 'null');
        if (/^[a-f0-9]{32}$/.test(saved?.id) && saved.expiresAt > Date.now()) return saved.id;
        const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
        localStorage.setItem(key, JSON.stringify({ id, expiresAt: Date.now() + 24 * 60 * 60 * 1000 }));
        return id;
    } catch {
        return null; // trình duyệt chặn lưu trữ: Core lọc trùng theo phiên
    }
}

// Đếm từ khoá khách tìm cho Admin; trang tự nó không ghi gì lúc dựng.
const searchTerm = document.querySelector('[data-vani-search-term]');
if (searchTerm) {
    const body = new FormData();
    body.append('q', searchTerm.dataset.vaniSearchTerm);
    navigator.sendBeacon?.(searchTerm.dataset.url, body);
}

/* ── Thông báo dùng chung: bấm nút đóng → ẩn thông báo ───────────────────────── */
document.addEventListener('click', (event) => {
    const close = event.target.closest('button[data-vani-notification-close]');
    if (!close) return;
    const item = close.closest('[data-vani-notification]');
    if (!item) return;
    removeWithAnimation(item, 'vani-notification-closing');
});
