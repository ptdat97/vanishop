// vani.recently-viewed — browser-local history, PDP beacon and recommendation cards.
(function () {
    function productViewViewerId() {
        try {
            const key = 'vani.product_viewer';
            const previous = JSON.parse(localStorage.getItem(key) || 'null');
            if (/^[a-f0-9]{32}$/.test(previous?.id) && previous.expiresAt > Date.now()) return previous.id;

            const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
            localStorage.setItem(key, JSON.stringify({ id, expiresAt: Date.now() + 24 * 60 * 60 * 1000 }));
            return id;
        } catch {
            return null;
        }
    }

    document.querySelectorAll('[data-vani-recently-viewed]').forEach((recent) => {
        const key = 'vani.recently_viewed';
        const current = Number(recent.dataset.productId);
        let ids = [];
        try {
            ids = (JSON.parse(localStorage.getItem(key) || '[]') || []).map(Number).filter((id) => id > 0);
        } catch {
            ids = [];
        }
        const others = ids.filter((id) => id !== current).slice(0, 6);
        try {
            localStorage.setItem(key, JSON.stringify([current, ...ids.filter((id) => id !== current)].slice(0, 30)));
        } catch {
            // Browser storage may be unavailable.
        }
        const body = new FormData();
        body.append('product_id', String(current));
        const viewerId = productViewViewerId();
        if (viewerId) body.append('viewer_id', viewerId);
        if (!(navigator.sendBeacon && navigator.sendBeacon(recent.dataset.viewUrl, body))) {
            fetch(recent.dataset.viewUrl, { method: 'POST', body, credentials: 'same-origin', keepalive: true }).catch(() => {});
        }
        if (others.length) {
            fetch(`${recent.dataset.productsUrl}?ids=${others.join(',')}`, { headers: { Accept: 'application/json', 'X-Vani-Locale': recent.dataset.locale || '' } })
                .then((response) => (response.ok ? response.json() : null))
                .then((json) => {
                    const cards = (json?.data || []).map((product) => {
                        const link = document.createElement('a');
                        link.href = recent.dataset.productUrl.replace('__slug__', encodeURIComponent(product.slug));
                        link.className = 'block text-sm';
                        if (product.image_url) {
                            const image = document.createElement('img');
                            image.src = product.image_url;
                            image.alt = '';
                            image.width = 300;
                            image.height = 400;
                            image.loading = 'lazy';
                            image.className = 'mb-2 aspect-[3/4] w-full rounded-[var(--radius-theme)] object-cover';
                            link.append(image);
                        }
                        const name = document.createElement('span');
                        name.className = 'block font-medium';
                        name.textContent = product.name || '';
                        link.append(name);
                        if (product.price?.min?.formatted) {
                            const price = document.createElement('span');
                            price.className = 'block text-primary';
                            price.textContent = product.price.min.formatted;
                            link.append(price);
                        }
                        return link;
                    });
                    if (!cards.length) return;
                    recent.querySelector('[data-vani-recently-viewed-list]').replaceChildren(...cards);
                    recent.hidden = false;
                })
                .catch(() => {});
        }
    });

    let viewed = [];
    try {
        viewed = (JSON.parse(localStorage.getItem('vani.recently_viewed') || '[]') || []).map(Number).filter((id) => id > 0);
    } catch {
        viewed = [];
    }
    document.querySelectorAll('[data-vani-recently-viewed-cart]').forEach((box) => {
        if (!viewed.length) return;
        const exclude = new Set((box.dataset.excludeSlugs || '').split(',').filter(Boolean));
        const limit = Number(box.dataset.limit) || 8;
        fetch(`${box.dataset.productsUrl}?ids=${viewed.slice(0, 30).join(',')}`, { headers: { Accept: 'application/json', 'X-Vani-Locale': box.dataset.locale || '' } })
            .then((response) => (response.ok ? response.json() : null))
            .then((json) => {
                const products = (json?.data || []).filter((product) => !exclude.has(product.slug)).slice(0, limit);
                if (!products.length) return;
                const list = box.querySelector('[data-vani-recently-viewed-cart-list]');
                const scroll = list.dataset.layout === 'scroll';
                list.replaceChildren(
                    ...products.map((product) => {
                        const link = document.createElement('a');
                        link.href = box.dataset.productUrl.replace('__slug__', encodeURIComponent(product.slug));
                        link.className = scroll ? 'block w-40 shrink-0 snap-start text-sm' : 'block text-sm';
                        if (product.image_url) {
                            const image = document.createElement('img');
                            image.src = product.image_url;
                            image.alt = '';
                            image.loading = 'lazy';
                            image.className = 'mb-2 aspect-[3/4] w-full rounded-[var(--radius-theme)] object-cover';
                            link.append(image);
                        }
                        const name = document.createElement('span');
                        name.className = 'block font-medium';
                        name.textContent = product.name || '';
                        link.append(name);
                        if (product.price?.min?.formatted) {
                            const price = document.createElement('span');
                            price.className = 'block text-primary';
                            price.textContent = product.price.min.formatted;
                            link.append(price);
                        }
                        return link;
                    }),
                );
                box.hidden = false;
            })
            .catch(() => {});
    });
})();
