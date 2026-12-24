import { mountMobileCategoryNav } from './mobile-category-nav.js';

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
                // Menu di động: tải danh mục (Storefront API) ở lần mở đầu; lỗi thì lần mở sau thử lại.
                if (dialog.matches('[data-vani-mobile-menu-dialog]')) {
                    mountMobileCategoryNav(dialog.querySelector('[data-vani-category-nav]'));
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
    document.querySelectorAll('form[data-vani-suggest]').forEach((form) => {
        const input = form.querySelector('input[name="q"]');
        const box = form.querySelector('[data-vani-suggest-box]');
        if (!input || !box) return;
        let timer;
        let controller;
        const group = (title, items, render) => {
            if (!items.length) return [];
            const heading = document.createElement('p');
            heading.className = 'px-2 pt-2 text-xs font-medium text-slate-500';
            heading.textContent = title;
            return [heading, ...items.map(render)];
        };
        const link = (item, label) => {
            const anchor = document.createElement('a');
            anchor.href = item.url;
            anchor.className = 'flex min-h-11 items-center gap-3 px-2 py-1 hover:bg-slate-100';
            if (item.image_url) {
                const image = document.createElement('img');
                image.src = item.image_url;
                image.alt = '';
                image.className = 'h-12 w-9 object-cover';
                anchor.append(image);
            }
            anchor.append(document.createTextNode(label ?? item.name ?? ''));
            return anchor;
        };
        const cancelPending = () => {
            clearTimeout(timer);
            controller?.abort();
        };
        const close = () => {
            cancelPending();
            box.hidden = true;
            box.replaceChildren();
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
                            ...group(t('suggest_products'), data.products, (item) => link(item)),
                            ...group(t('suggest_categories'), data.categories, (item) => link(item)),
                            ...group(t('suggest_brands'), data.brands, (item) => link(item)),
                        ];
                        if (!nodes.length) return close();
                        const all = link({ url: data.search_url }, t('suggest_all'));
                        all.classList.add('mt-1', 'border-t', 'border-slate-100', 'font-medium');
                        box.replaceChildren(...nodes, all);
                        box.hidden = false;
                    })
                    .catch(() => {
                        if (!request.signal.aborted) close();
                    });
            }, 200);
        });
        input.addEventListener('keydown', (event) => event.key === 'Escape' && close());
        form.closest('dialog')?.addEventListener('close', close);
        document.addEventListener('click', (event) => !form.contains(event.target) && close());
    });
}
