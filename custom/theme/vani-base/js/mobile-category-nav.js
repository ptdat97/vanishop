/*
 * Menu di động (theme::partials.mobile-menu-content).
 *
 * Hai nguồn, chuẩn hoá về cùng một node `{key, name, url, badge, badge_label, image_url, banners, children}`:
 * - Menu "Di động" của Admin (đã phân giải ở server, nhúng ở `script[data-cnav-items]`). Mục cấp 1 chưa gắn banner mà có
 *   ảnh riêng thì ảnh đó là banner.
 * - Chưa có menu → cây danh mục Catalog qua Storefront API (`data-source`, X-Vani-Locale), tải lần đầu mở drawer;
 *   không có banner (muốn có banner thì tạo menu "Di động").
 * Mục cấp 1 có con hoặc có banner là một tab ở dải ngang; còn lại là link sau các tab.
 * Markup lấy từ <template data-cnav-template="…"> do Blade render; JS chỉ điền chữ bằng
 * textContent, link và ảnh.
 *
 * Nội dung chỉ dựa vào cấu trúc cây (dùng chung mọi ngành hàng):
 * - Cấp 2 có con → dòng lớn có mũi tên, mở tầng con liệt kê cấp 3; cấp 2 không con → dòng lớn là link.
 * - Không mục cấp 2 nào có con mà có ảnh → liệt kê thẳng bằng danh sách có ảnh như ở tầng con.
 */

const SLUG_PLACEHOLDER = '__vani_slug__';

/** Danh sách có ảnh thay cho dòng lớn: không mục nào có con và ít nhất một mục có ảnh. */
export function isIllustratedList(children) {
    return children.every((child) => child.children.length === 0) && children.some((child) => safeUrl(child.image_url));
}

/** Menu Admin (`{label, url, badge, badge_label, image_url, banners, children}`) → node. */
export function fromMenu(items, path = 'm', level = 1) {
    return (items ?? []).map((item, index) => {
        const key = `${path}${index}`;
        const children = fromMenu(item.children, `${key}-`, level + 1);
        const image = item.image_mobile_url ?? item.image_url ?? null;
        const attached = item.banners ?? [];
        return {
            key,
            name: item.label ?? '',
            url: item.url ?? null,
            badge: item.badge ?? null,
            badge_label: item.badge_label ?? null,
            image_url: image,
            banners: attached.length === 0 && level === 1 && image ? [{ label: null, alt: item.label ?? '', url: item.url ?? null, image: { url: image } }] : attached,
            tab: children.length > 0 || attached.length > 0,
            children,
        };
    });
}

/** Cây danh mục Catalog (Storefront API) → node. */
export function fromCatalog(nodes, categoryUrl) {
    return (nodes ?? []).map((node) => ({
        key: String(node.id),
        name: node.name ?? '',
        url: categoryUrl(node.slug),
        badge: null,
        image_url: node.image_url ?? null,
        banners: [],
        tab: (node.children ?? []).length > 0,
        children: fromCatalog(node.children, categoryUrl),
    }));
}

/** Link hợp lệ để gắn vào href (http(s), cùng site, mailto/tel) — chặn `javascript:` và giá trị lạ. */
const safeUrl = (value) => (typeof value === 'string' && /^(https?:\/\/|\/(?!\/)|mailto:|tel:)/i.test(value.trim()) ? value : null);

export function mountMobileCategoryNav(root) {
    if (!root || root.dataset.state === 'ready' || root.dataset.state === 'loading') return;

    const tabList = root.querySelector('[data-cnav-tabs]');
    const rowsBox = root.querySelector('[data-cnav-rows-box]');
    const rows = root.querySelector('[data-cnav-rows]');
    const tabStrip = root.querySelector('[data-cnav-tab-strip]');
    const scroller = root.querySelector('[data-cnav-scroll]');
    const panelsBox = root.querySelector('[data-cnav-panels]');
    const skeletons = [...root.querySelectorAll('[data-cnav-skeleton]')];
    const errorBox = root.querySelector('[data-cnav-error]');
    const emptyStore = root.querySelector('[data-cnav-empty-store]');
    const main = root.querySelector('[data-cnav-main]');
    const sub = root.querySelector('[data-cnav-sub]');
    const panels = new Map();
    let subOpener = null;
    let tabs = [];

    const template = (name) => root.querySelector(`template[data-cnav-template="${name}"]`)?.content.firstElementChild?.cloneNode(true) ?? null;
    const categoryUrl = (slug) => root.dataset.categoryUrl.replace(SLUG_PLACEHOLDER, encodeURIComponent(slug));
    const setText = (element, selector, text) => {
        const target = element.querySelector(selector);
        if (target) target.textContent = text ?? '';
    };
    const setLink = (element, url) => {
        const href = safeUrl(url);
        if (element && href) element.setAttribute('href', href);
    };
    const showBadge = (element, node) => {
        const badge = node.badge ? element.querySelector(`[data-cnav-badge="${node.badge}"]`) : null;
        if (!badge) return;
        badge.hidden = false;
        if (node.badge_label) badge.textContent = node.badge_label;
        badge.parentElement.dataset.badge = node.badge;
    };

    function showImage(thumb, image, url, fallbackText) {
        const initial = thumb.querySelector('[data-cnav-initial]');
        const fallback = () => {
            image.remove();
            if (initial) {
                initial.textContent = (fallbackText ?? '').trim().charAt(0);
                initial.hidden = false;
            }
        };
        if (!safeUrl(url)) {
            fallback();
            return;
        }
        thumb.classList.add('animate-pulse');
        const done = () => thumb.classList.remove('animate-pulse');
        image.addEventListener('load', done, { once: true });
        image.addEventListener('error', () => {
            done();
            fallback();
        }, { once: true });
        image.src = url;
    }

    function buildLink(type, node) {
        const element = template(type);
        setLink(element.querySelector('[data-cnav-link]'), node.url);
        setText(element, '[data-cnav-name]', node.name);
        showBadge(element, node);
        return element;
    }

    /** Dòng có ảnh tròn; cả danh sách không có ảnh thì chỉ còn chữ. Cuối danh sách là "Xem tất cả" khi mục cha có link. */
    function fillItems(list, parent) {
        const illustrated = parent.children.some((child) => safeUrl(child.image_url));
        parent.children.forEach((child) => {
            const item = buildLink('item', child);
            const thumb = item.querySelector('[data-cnav-thumb]');
            if (illustrated) showImage(thumb, item.querySelector('[data-cnav-image]'), child.image_url, child.name);
            else thumb.remove();
            list.append(item);
        });
        if (safeUrl(parent.url)) list.append(buildLink('item-all', { name: parent.name, url: parent.url }));
    }

    function buildGroup(node) {
        const element = buildLink('group', node);
        element.querySelector('[data-cnav-open]').vaniNode = node;
        return element;
    }

    function buildBanner(banner) {
        const element = template('banner');
        const image = element.querySelector('[data-cnav-image]');
        const caption = element.querySelector('[data-cnav-name]');
        setLink(element.querySelector('[data-cnav-link]'), banner.url);
        // Có chữ dưới ảnh thì chữ đó đã là tên link, không đọc lặp.
        image.alt = banner.label ? '' : (banner.alt ?? '');
        if (banner.image.srcset) image.srcset = banner.image.srcset;
        image.src = banner.image.url;
        if (banner.label) caption.textContent = banner.label;
        else caption.remove();
        return element;
    }

    function buildPanel(node, tab) {
        const panel = template('panel');
        panel.id = `${tab.id}-panel`;
        panel.setAttribute('aria-labelledby', tab.id);

        const list = panel.querySelector('[data-cnav-list]');
        if (isIllustratedList(node.children)) {
            fillItems(list, node);
        } else {
            node.children.forEach((child) => list.append(child.children.length > 0 ? buildGroup(child) : buildLink('leaf', child)));
            if (safeUrl(node.url)) list.append(buildLink('all', { name: node.name, url: node.url }));
        }
        const bannerList = panel.querySelector('[data-cnav-banners]');
        const banners = node.banners.filter((banner) => safeUrl(banner.image?.url));
        if (banners.length === 0) bannerList.remove();
        else bannerList.append(...banners.map(buildBanner));

        return panel;
    }

    function openSub(opener) {
        const node = opener.vaniNode;
        const list = sub.querySelector('[data-cnav-sub-list]');
        setText(sub, '[data-cnav-sub-name]', node.name);
        list.replaceChildren();
        fillItems(list, node);
        subOpener = opener;
        main.hidden = true;
        sub.hidden = false;
        list.scrollTop = 0;
        sub.querySelector('[data-cnav-back]').focus();
    }

    function closeSub() {
        if (sub.hidden) return;
        sub.hidden = true;
        main.hidden = false;
        subOpener?.focus();
        subOpener = null;
    }

    function centerTab(tab, behavior = 'smooth') {
        if (!tabStrip || !tab) return;
        tabStrip.scrollTo({ left: tab.offsetLeft - (tabStrip.clientWidth - tab.offsetWidth) / 2, behavior });
    }

    function select(tab, { focus = false, behavior = 'smooth' } = {}) {
        tabs.forEach((item) => {
            const active = item === tab;
            item.setAttribute('aria-selected', String(active));
            item.tabIndex = active ? 0 : -1;
        });
        const key = tab.dataset.key;
        if (!panels.has(key)) {
            const panel = buildPanel(tab.vaniNode, tab);
            panels.set(key, panel);
            panelsBox.append(panel);
        }
        panels.forEach((panel, panelKey) => {
            panel.hidden = panelKey !== key;
        });
        if (scroller) scroller.scrollTop = 0;
        centerTab(tab, behavior);
        if (focus) tab.focus();
    }

    function render(nodes) {
        setLoading(false);
        tabList.replaceChildren();
        panelsBox.replaceChildren();
        panels.clear();
        const branchNodes = nodes.filter((node) => node.tab);
        const rowNodes = nodes.filter((node) => !node.tab);
        tabs = branchNodes.map((node) => {
            const tab = template('tab');
            tab.id = `vani-cnav-tab-${node.key}`;
            tab.dataset.key = node.key;
            tab.setAttribute('aria-controls', `${tab.id}-panel`);
            tab.vaniNode = node;
            setText(tab, '[data-cnav-name]', node.name);
            showBadge(tab, node);
            tabList.append(tab);
            return tab;
        });
        rows?.replaceChildren();
        rowNodes.forEach((node) => {
            rows?.append(buildLink('row', node));
        });
        if (tabStrip) {
            tabStrip.hidden = nodes.length === 0;
            tabStrip.toggleAttribute('data-links-only', branchNodes.length === 0);
        }
        if (rowsBox) rowsBox.hidden = rowNodes.length === 0;
        if (emptyStore) emptyStore.hidden = nodes.length > 0;
        if (tabs[0]) select(tabs[0], { behavior: 'instant' });
        root.dataset.state = 'ready';
    }

    function setLoading(loading) {
        skeletons.forEach((skeleton) => {
            skeleton.hidden = !loading;
        });
    }

    async function load() {
        root.dataset.state = 'loading';
        if (errorBox) errorBox.hidden = true;
        setLoading(true);
        try {
            const json = await window.vani.request('GET', root.dataset.source);
            render(fromCatalog(Array.isArray(json.data) ? json.data : [], categoryUrl));
        } catch (error) {
            console.error('Không tải được danh mục.', error);
            setLoading(false);
            if (errorBox) errorBox.hidden = false;
            root.dataset.state = 'error';
        }
    }

    if (!root.dataset.cnavBound) {
        root.dataset.cnavBound = '1';
        root.addEventListener('click', (event) => {
            const tab = event.target.closest('[role="tab"]');
            if (tab && tabs.includes(tab)) {
                if (tab.getAttribute('aria-selected') !== 'true') select(tab);
                return;
            }
            const opener = event.target.closest('[data-cnav-open]');
            if (opener) openSub(opener);
            if (event.target.closest('[data-cnav-back]')) closeSub();
            if (event.target.closest('[data-cnav-retry]')) load();
        });
        // Mở lại menu luôn bắt đầu từ tầng gốc.
        root.closest('dialog')?.addEventListener('close', closeSub);
        // Bàn phím cho tablist ngang: ← → Home End (Enter/Space = bấm).
        root.addEventListener('keydown', (event) => {
            const index = tabs.indexOf(event.target);
            if (index < 0) return;
            const next = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: tabs.length - 1 }[event.key];
            if (next === undefined) return;
            event.preventDefault();
            select(tabs[(next + tabs.length) % tabs.length], { focus: true });
        });
    }

    const embedded = root.querySelector('script[data-cnav-items]');
    if (embedded) {
        let items = [];
        try {
            items = JSON.parse(embedded.textContent || '[]');
        } catch {
            items = [];
        }
        render(fromMenu(Array.isArray(items) ? items : []));
        return;
    }
    load();
}
