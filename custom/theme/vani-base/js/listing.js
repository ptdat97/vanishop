let pendingListing;
let renderedListingUrl;

function listingLocation(url) {
    const { pathname, search } = new URL(url, window.location.href);
    return pathname + search;
}

/**
 * Khách chọn lọc trong ngăn đang mở: ngăn của danh sách mới mở lại ngay (không hiệu ứng), giữ vị trí cuộn và focus ở mục vừa
 * chọn để chọn tiếp. Đóng ngăn thì focus về nút Bộ lọc.
 */
function rememberFilters(dialog) {
    const scrollTop = dialog.querySelector('[data-vani-filter-scroll]')?.scrollTop ?? 0;
    const option = document.activeElement?.closest('[data-filter-option]')?.dataset.filterOption;
    const group = document.activeElement?.closest('details[data-filter]')?.dataset.filter;
    return (next) => {
        const restored = next.querySelector('#vani-listing-filters');
        if (!restored) return;
        restored.classList.add('vani-drawer-instant');
        restored.showModal();
        requestAnimationFrame(() => {
            restored.classList.remove('vani-drawer-instant');
            const status = restored.querySelector('[data-vani-filter-status]');
            if (status) status.textContent = next.querySelector('[data-vani-listing-count]')?.textContent.trim() ?? '';
        });
        const fields = group ? restored.querySelector(`details[data-filter="${CSS.escape(group)}"]`) : null;
        const target = option && fields
            ? [...fields.querySelectorAll('[data-filter-option]')].find((link) => link.dataset.filterOption === option)
            : null;
        (target ?? fields?.querySelector('summary') ?? restored.querySelector('[data-vani-filter-results]'))?.focus({ preventScroll: true });
        const scroller = restored.querySelector('[data-vani-filter-scroll]');
        if (scroller) scroller.scrollTop = scrollTop;
        restored.addEventListener('close', () => {
            next.querySelector('[data-vani-drawer-open="vani-listing-filters"]')?.focus({ preventScroll: true });
        });
    };
}

/** Trang danh sách (tìm kiếm, danh mục, thương hiệu, lọc, phân trang) không tải lại: lấy HTML (trang cache được), thay vùng [data-vani-listing]. */
export async function listing(url, { push = true, focus = null, scrollToResults = false } = {}) {
    pendingListing?.abort();
    const current = document.querySelector('[data-vani-listing]');
    if (!current) {
        window.location.href = url;
        return;
    }
    const request = new AbortController();
    pendingListing = request;
    current.setAttribute('aria-busy', 'true');
    const status = document.querySelector('[data-vani-listing-status]');
    if (status) status.textContent = '';
    try {
        const html = await window.vani.request('GET', url, null, { as: 'text', signal: request.signal });
        const page = new DOMParser().parseFromString(html, 'text/html');
        const next = page.querySelector('[data-vani-listing]');
        if (!next) throw new Error('no listing');
        if (request.signal.aborted) return;
        const scrollY = window.scrollY;
        const filters = current.querySelector('#vani-listing-filters[open]');
        const restoreFilters = push && filters ? rememberFilters(filters) : null;
        filters?.close();
        // Nhóm bộ lọc (<details open>) khách đã thu gọn giữ thu gọn sau khi dựng lại.
        current.querySelectorAll('#vani-listing-filters details[data-filter]:not([open])').forEach(({ dataset }) => {
            next.querySelector(`#vani-listing-filters details[data-filter="${CSS.escape(dataset.filter)}"]`)?.removeAttribute('open');
        });
        current.replaceWith(next);
        if (restoreFilters) {
            restoreFilters(next);
        } else if (filters) {
            next.querySelector('[data-vani-drawer-open="vani-listing-filters"]')?.focus({ preventScroll: true });
        } else if (focus === 'sort') {
            next.querySelector('#vani-listing-sort')?.focus({ preventScroll: true });
        } else if (focus === 'results') {
            next.focus({ preventScroll: true });
        }
        const heading = page.querySelector('h1');
        if (heading && document.querySelector('h1')) document.querySelector('h1').textContent = heading.textContent;
        document.title = page.title || document.title;
        if (push) history.pushState(null, '', url);
        renderedListingUrl = listingLocation(url);
        if (scrollToResults) next.scrollIntoView({ block: 'start' });
        else if (push) window.scrollTo({ top: scrollY, behavior: 'instant' });
        if (status) status.textContent = next.querySelector('[data-vani-listing-count]')?.textContent.trim() ?? '';
        document.dispatchEvent(new CustomEvent('vani:content-updated', { detail: { element: next } }));
    } catch {
        if (!request.signal.aborted) window.location.href = url;
    } finally {
        if (pendingListing === request) {
            pendingListing = undefined;
            current.removeAttribute('aria-busy');
        }
    }
}

export function mountListingNavigation() {
    // Danh sách sản phẩm: lọc và phân trang không tải lại trang (link thường cho SEO; mở tab mới/ctrl+click giữ nguyên).
    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-vani-listing] a[href]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target) return;
        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin || url.pathname !== window.location.pathname || url.hash) return;
        event.preventDefault();
        // Link lọc dựng theo kết quả đang hiện: chờ lượt lọc trước xong, nếu không lựa chọn trước sẽ mất.
        if (link.matches('[data-filter-option]') && link.closest('[data-vani-listing]').getAttribute('aria-busy') === 'true') return;
        listing(url.href, { focus: 'results', scrollToResults: Boolean(link.closest('[data-vani-pagination]')) });
    });
    const submit = (form) => {
        const url = new URL(form.action);
        // Giá gõ theo đơn vị chính, URL theo đơn vị nhỏ nhất của tiền tệ (20 đô la → 2000).
        const scale = Number(form.dataset.priceScale ?? 1);
        const fields = [...new FormData(form)].filter(([, value]) => value !== '')
            .map(([name, value]) => [name, name.startsWith('price_') ? String(Math.round(Number(value) * scale)) : value]);
        url.search = new URLSearchParams(fields).toString();
        listing(url.href, { focus: form.matches('[data-vani-sort]') ? 'sort' : 'results' });
    };
    document.addEventListener('change', (event) => {
        if (event.target.matches('#vani-listing-sort')) submit(event.target.form);
    });
    document.addEventListener('submit', (event) => {
        if (!event.target.matches('[data-vani-sort], [data-vani-listing-range]') || event.defaultPrevented) return;
        event.preventDefault();
        submit(event.target);
    });
    if (document.querySelector('[data-vani-listing]')) {
        renderedListingUrl = listingLocation(window.location.href);
        window.addEventListener('popstate', () => {
            if (listingLocation(window.location.href) === renderedListingUrl) {
                pendingListing?.abort();
                return;
            }
            listing(window.location.href, { push: false });
        });
    }
}
