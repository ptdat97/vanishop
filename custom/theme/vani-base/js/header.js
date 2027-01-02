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

// Ô tìm kiếm: gợi ý sản phẩm, danh mục, thương hiệu khi gõ ≥ 2 ký tự (Storefront API). Dựng bằng DOM, không chèn HTML.
export function mountSearchSuggestions(t) {
    const create = (tag, className, text) => {
        const element = document.createElement(tag);
        element.className = className;
        if (text) element.textContent = text;
        return element;
    };
    const group = (title, items, listClass, render) => {
        if (!items.length) return [];
        const section = create('section', '');
        const list = create('ul', listClass);
        list.append(...items.map((item) => {
            const row = create('li', '');
            row.append(render(item));
            return row;
        }));
        section.append(create('h3', 'vani-panel-title mb-3', title), list);
        return [section];
    };
    const link = (url, className, text) => {
        const anchor = create('a', className, text);
        anchor.href = url;
        return anchor;
    };
    const chip = (item) => link(item.url, 'inline-flex min-h-11 items-center rounded-theme bg-subtle px-4 py-2 text-foreground transition-colors hover:bg-border', item.name);
    // Điện thoại: hàng ảnh nhỏ + tên; từ md: thẻ ảnh dọc.
    const productCard = (item) => {
        const anchor = link(item.url, 'flex items-center gap-4 md:flex-col md:items-stretch md:gap-3');
        const frame = 'aspect-2/3 w-12 shrink-0 bg-subtle md:w-full';
        if (item.image_url) {
            const image = create('img', `${frame} object-cover`);
            image.src = item.image_url;
            image.alt = '';
            anchor.append(image);
        } else {
            anchor.append(create('span', frame));
        }
        const name = create('span', 'min-w-0');
        name.append(create('span', 'vani-hover-underline', item.name));
        anchor.append(name);
        return anchor;
    };
    document.querySelectorAll('form[data-vani-suggest]').forEach((form) => {
        const input = form.querySelector('input[name="q"]');
        const box = form.querySelector('[data-vani-suggest-box]');
        if (!input || !box) return;
        const status = form.querySelector('[data-vani-suggest-status]');
        const popular = form.querySelector('[data-vani-search-popular]');
        let timer;
        let controller;
        const show = (nodes, message = '') => {
            box.replaceChildren(...nodes);
            box.hidden = !nodes.length;
            if (status) status.textContent = message;
            if (popular) popular.hidden = nodes.length > 0;
        };
        const cancelPending = () => {
            clearTimeout(timer);
            controller?.abort();
        };
        const close = () => {
            cancelPending();
            show([]);
        };
        input.addEventListener('input', () => {
            const query = input.value.trim();
            if (query.length < 2) return close();
            cancelPending();
            timer = setTimeout(() => {
                const request = new AbortController();
                controller = request;
                window.vani.request('GET', form.dataset.vaniSuggest, { q: query }, { signal: request.signal })
                    .then((json) => {
                        if (request.signal.aborted) return;
                        const data = json?.data;
                        if (!data) return close();
                        const nodes = [
                            ...group(t('suggest_categories'), data.categories, 'flex flex-wrap gap-2', chip),
                            ...group(t('suggest_products'), data.products, 'grid gap-3 md:grid-cols-5 md:gap-5', productCard),
                            ...group(t('suggest_brands'), data.brands, 'flex flex-wrap gap-2', chip),
                        ];
                        if (!nodes.length) return show([], t('suggest_none', { query }));
                        show([...nodes, link(data.search_url, 'vani-text-link', t('suggest_all'))]);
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
