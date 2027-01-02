/**
 * Menu trang tài khoản (<details>, mở / đóng không cần JS): trên điện thoại bấm ra ngoài thì đóng, Escape đóng và trả focus về
 * <summary>. Máy tính luôn mở bằng CSS; trình duyệt chưa có ::details-content thì mở sẵn ở đây.
 */
export function mountAccountMenu() {
    const menu = document.querySelector('details[data-vani-account-menu-root]');
    if (!menu) return;
    const summary = menu.querySelector(':scope > summary');
    const collapsible = () => menu.open && summary.checkVisibility();
    document.addEventListener('pointerdown', (event) => {
        if (collapsible() && event.target instanceof Node && !menu.contains(event.target)) menu.open = false;
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !collapsible()) return;
        menu.open = false;
        summary.focus();
    });
    if (!CSS.supports('selector(::details-content)')) {
        const desktop = window.matchMedia('(min-width: 48rem)');
        const sync = () => desktop.matches && (menu.open = true);
        sync();
        desktop.addEventListener('change', sync);
    }
}

/** Cột chân trang trên máy tính: trình duyệt chưa có ::details-content thì mở sẵn (CSS ẩn <summary>). Điện thoại là accordion đóng sẵn. */
export function mountFooterSections() {
    if (CSS.supports('selector(::details-content)')) return;
    const desktop = window.matchMedia('(min-width: 48rem)');
    const sync = () => document.querySelectorAll('[data-vani-footer-section]').forEach((section) => (section.open = desktop.matches));
    sync();
    desktop.addEventListener('change', sync);
}

/**
 * Menu chính máy tính, chỉnh trên Basecoat navigation-menu:
 * - Đổi panel thay nội dung ngay: bỏ hiệu ứng kéo giãn từ panel cũ sang panel mới (Basecoat chỉ chạy khi `panel.animate` là hàm),
 *   vì panel mega rộng hết màn hình còn panel thường rộng ~200px nên nội dung bị giật.
 * - Panel đang mở mà chuột lướt qua mục khác (rê chéo xuống panel): chỉ đổi khi chuột dừng ở mục đó.
 * - Ảnh banner tải khi chuột vào menu, trước lúc panel mở.
 */
export function mountMainMenu() {
    const root = document.querySelector('[data-vani-header="desktop"] .navigation-menu');
    if (!root) return;
    // Gạch chân mục của trang đang mở (kể cả khi trang nằm trong panel của mục đó).
    const here = window.location.origin + window.location.pathname;
    [...root.querySelectorAll('a[href]')].find((link) => link.href === here)?.closest('.navigation-menu > ul > li')?.setAttribute('data-vani-current', '');
    root.querySelectorAll('[data-popover]').forEach((panel) => {
        panel.animate = undefined;
    });
    root.addEventListener('pointerenter', () => {
        root.querySelectorAll('[data-vani-mega-menu] img[loading="lazy"]').forEach((image) => {
            image.loading = 'eager';
        });
    }, { once: true });

    let switchTimer;
    root.addEventListener('pointerenter', (event) => {
        const item = event.target;
        if (!event.isTrusted || event.pointerType !== 'mouse' || !item.matches('.navigation-menu > ul > li > :is(button, a)')) return;
        clearTimeout(switchTimer);
        const opened = root.querySelector('button[aria-expanded="true"]');
        if (!opened || opened === item) return;
        event.stopPropagation();
        switchTimer = setTimeout(() => {
            if (item.matches(':hover')) item.dispatchEvent(new PointerEvent('pointerenter', { pointerType: 'mouse' }));
        }, 120);
    }, { capture: true });
}

export function mountDialogs() {
    const dialogOpeners = new WeakMap();
    // Popup cần mở ngay khi tải trang (vd. lỗi mã giảm giá sau khi gửi form không qua JS).
    document.querySelectorAll('dialog[data-vani-modal-autoopen]').forEach((dialog) => {
        if (!dialog.open) dialog.showModal();
    });
    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const opener = event.target.closest('[data-vani-drawer-open], [data-vani-modal-open]');
        if (opener) {
            const dialogId = opener.dataset.vaniDrawerOpen || opener.dataset.vaniModalOpen;
            const dialog = document.getElementById(dialogId);
            if (dialog instanceof HTMLDialogElement && !dialog.open) {
                event.preventDefault();
                dialogOpeners.set(dialog, opener);
                dialog.showModal();
                // Menu di động: mã và danh mục (Storefront API) tải ở lần mở đầu, khung chờ hiện trong lúc đó. Mã không tải được
                // thì đóng lại để khách bấm lần nữa; danh mục lỗi có nút thử lại trong menu.
                if (dialog.matches('[data-vani-mobile-menu-dialog]')) {
                    import('./mobile-category-nav.js')
                        .then(({ mountMobileCategoryNav }) => mountMobileCategoryNav(dialog.querySelector('[data-vani-category-nav]')))
                        .catch((error) => {
                            console.error('Không tải được menu di động.', error);
                            dialog.close();
                        });
                }
            }
            return;
        }

        const closeButton = event.target.closest('[data-vani-drawer-close], [data-vani-filter-results]');
        if (closeButton) {
            closeButton.closest('dialog.vani-drawer')?.close();
            return;
        }

        const modalCloseButton = event.target.closest('[data-vani-modal-close]');
        if (modalCloseButton) {
            modalCloseButton.closest('dialog.vani-modal')?.close();
            return;
        }

        if (event.target instanceof HTMLDialogElement && event.target.matches('.vani-drawer, .vani-modal')) {
            event.target.close();
        }
    });
    document.addEventListener('close', (event) => {
        if (!(event.target instanceof HTMLDialogElement) || !event.target.matches('.vani-drawer, .vani-modal')) return;
        dialogOpeners.get(event.target)?.focus();
        dialogOpeners.delete(event.target);
    }, true);
}

// Khung tìm kiếm (theme::partials.search-drawer-content): dải sản phẩm mới nhất tải ở lần mở đầu; gõ ≥ 2 ký tự thì gợi ý danh mục,
// thương hiệu, sản phẩm. Cả hai từ Storefront API, dựng bằng DOM, không chèn HTML.
export function mountSearchSuggestions(t) {
    const create = (tag, className, text) => {
        const element = document.createElement(tag);
        element.className = className;
        if (text) element.textContent = text;
        return element;
    };
    const link = (url, className, text) => {
        const anchor = create('a', className, text);
        anchor.href = url;
        return anchor;
    };
    const row = (child) => {
        const item = create('li', 'min-w-0');
        item.append(child);
        return item;
    };
    // Một cột chữ: tiêu đề mờ, mỗi dòng một link.
    const column = (title, items) => {
        if (!items.length) return [];
        const section = create('section', '');
        const list = create('ul', '');
        list.append(...items.map((item) => {
            const anchor = link(item.url, 'vani-search-link');
            anchor.append(create('span', 'vani-hover-underline', item.name));
            return row(anchor);
        }));
        section.append(create('h3', 'mb-1 text-muted', title), list);
        return [section];
    };
    const productCard = (item) => {
        const anchor = link(item.url, 'group block');
        const frame = 'aspect-2/3 w-full bg-subtle';
        if (item.image_url) {
            const image = create('img', `${frame} object-cover`);
            image.alt = '';
            image.loading = 'lazy';
            image.src = item.image_url;
            anchor.append(image);
        } else {
            anchor.append(create('span', `${frame} block`));
        }
        const name = create('span', 'mt-3 block px-3 text-sm leading-snug wrap-anywhere md:px-5');
        name.append(create('span', 'vani-hover-underline', item.name));
        anchor.append(name);
        return row(anchor);
    };
    const productStrip = (items) => {
        const list = create('ul', 'grid grid-cols-3 gap-x-px gap-y-6');
        list.append(...items.map(productCard));
        return list;
    };
    document.querySelectorAll('form[data-vani-suggest]').forEach((form) => {
        const input = form.querySelector('input[name="q"]');
        const box = form.querySelector('[data-vani-suggest-box]');
        if (!input || !box) return;
        const status = form.querySelector('[data-vani-suggest-status]');
        const initial = form.querySelector('[data-vani-search-default]');
        const products = form.querySelector('[data-vani-search-products]');
        let timer;
        let controller;
        const show = (nodes, message = '') => {
            box.replaceChildren(...nodes);
            box.hidden = !nodes.length;
            if (status) status.textContent = message;
            if (initial) initial.hidden = nodes.length > 0;
        };
        const cancelPending = () => {
            clearTimeout(timer);
            controller?.abort();
        };
        const close = () => {
            cancelPending();
            show([]);
        };
        // Mở khung là ô nhập nhận focus: lúc đó mới tải. Lỗi thì bỏ khung chờ, lần mở sau tải lại.
        const loadProducts = () => {
            products.hidden = false;
            window.vani.request('GET', form.dataset.products, { per_page: 6 })
                .then(({ data }) => {
                    products.replaceChildren(...data.map((item) => productCard({ ...item, url: form.dataset.productUrl.replace('__vani_slug__', encodeURIComponent(item.slug)) })));
                    products.hidden = data.length === 0;
                    products.removeAttribute('aria-busy');
                })
                .catch(() => {
                    products.hidden = true;
                    input.addEventListener('focus', loadProducts, { once: true });
                });
        };
        if (products) input.addEventListener('focus', loadProducts, { once: true });
        input.addEventListener('input', () => {
            const query = input.value.trim();
            if (query.length < 2) return close();
            cancelPending();
            timer = setTimeout(() => {
                const request = new AbortController();
                controller = request;
                window.vani.request('GET', form.dataset.vaniSuggest, { q: query, limit: 6 }, { signal: request.signal })
                    .then((json) => {
                        if (request.signal.aborted) return;
                        const data = json?.data;
                        if (!data) return close();
                        const columns = [...column(t('suggest_categories'), data.categories), ...column(t('suggest_brands'), data.brands)];
                        if (!columns.length && !data.products.length) return show([], t('suggest_none', { query }));
                        const nodes = [];
                        if (columns.length) {
                            const grid = create('div', 'grid grid-cols-2 gap-x-5 px-5');
                            grid.append(...columns);
                            nodes.push(grid);
                        }
                        if (data.products.length) nodes.push(productStrip(data.products));
                        show([...nodes, link(data.search_url, 'vani-text-link mx-5', t('suggest_all'))]);
                    })
                    .catch(() => {
                        if (!request.signal.aborted) close();
                    });
            }, 200);
        });
        input.addEventListener('keydown', (event) => event.key === 'Escape' && close());
        form.closest('dialog')?.addEventListener('close', close);
    });
}
