// vani.wishlist — tô nút tim theo danh sách của khách và thêm/bỏ không tải lại trang (đặc tả §2).
// Khách vãng lai: danh sách trong localStorage; đăng nhập: server, lần đầu gộp danh sách của trình duyệt rồi xoá bản cục bộ.
(function () {
    const script = document.querySelector('script[data-vani-wishlist-script]');
    if (!script) return;
    const KEY = 'vani.wishlist';
    const MAX = 100;
    const config = script.dataset;
    // Request qua theme (window.vani.request: CSRF, ngôn ngữ, lỗi thống nhất); theme không có → lỗi, chỗ gọi tự bỏ qua.
    const request = window.vani?.request ?? (() => Promise.reject(new Error('window.vani.request')));
    let ids = new Set();
    let session = null;

    const readLocal = () => {
        try {
            const parsed = JSON.parse(localStorage.getItem(KEY) || '[]');
            return Array.isArray(parsed) ? parsed.map(Number).filter((id) => id > 0).slice(0, MAX) : [];
        } catch {
            return [];
        }
    };
    const writeLocal = (list) => {
        try {
            if (list.length) localStorage.setItem(KEY, JSON.stringify(list.slice(0, MAX)));
            else localStorage.removeItem(KEY);
        } catch {
            // trình duyệt chặn lưu trữ: bỏ qua
        }
    };
    // Storefront API bằng phiên cùng nguồn (ADR-044) qua window.vani.request của theme (CSRF, thử lại khi hết phiên 419),
    // phản hồi `{data: {...}}`; lỗi → null.
    const call = (method, url, body = null) => request(method, url, body).then((json) => json?.data ?? null, () => null);

    // Toast khai báo ở WishlistServiceProvider (storefrontToast()); lỗi từ server có câu riêng nên gọi thẳng.
    const toast = (key, params = {}) => document.dispatchEvent(new CustomEvent('vani:toast', { detail: { id: `vani.wishlist:${key}`, params } }));
    const failed = (error) => error?.message && window.vani?.toast?.show?.(error.message, 'error');

    const render = () => {
        document.querySelectorAll('[data-vani-wishlist]').forEach((wrapper) => {
            const active = ids.has(Number(wrapper.dataset.vaniWishlist));
            const button = wrapper.querySelector('[data-vani-wishlist-button]');
            const label = wrapper.querySelector('[data-vani-wishlist-label]');
            button?.setAttribute('aria-pressed', active ? 'true' : 'false');
            if (label) label.textContent = active ? config.labelRemove : config.labelAdd;
        });
        // Header máy tính + thanh đáy điện thoại.
        document.querySelectorAll('[data-vani-wishlist-count]').forEach((count) => {
            count.textContent = ids.size ? String(ids.size) : '';
            count.hidden = ids.size === 0;
        });
    };

    const guest = document.querySelector('[data-wishlist-guest]');
    let pendingPreview;
    const loadGuest = async () => {
        if (!guest) return;
        pendingPreview?.abort();
        const items = guest.querySelector('[data-guest-items]');
        const retry = guest.querySelector('[data-guest-retry]');
        retry.hidden = true;
        guest.querySelector('[data-guest-empty]').hidden = ids.size > 0;
        if (!ids.size) {
            items.replaceChildren();
            return;
        }
        const controller = new AbortController();
        pendingPreview = controller;
        try {
            // Trả HTML; Accept JSON để lỗi kiểm tra dữ liệu trả 422 thay vì chuyển trang.
            const html = await request('POST', guest.dataset.wishlistGuest, { product_ids: [...ids].reverse() }, {
                as: 'text', signal: controller.signal, headers: { Accept: 'application/json' },
            });
            if (controller.signal.aborted) return;
            items.innerHTML = html;
            document.dispatchEvent(new CustomEvent('vani:content-updated', { detail: { element: items } }));
        } catch {
            if (!controller.signal.aborted) retry.hidden = false;
        }
    };
    guest?.querySelector('[data-guest-retry]').addEventListener('click', loadGuest);

    const start = (detail) => {
        if (session) return;
        session = detail;
        if (!session.signed_in) {
            ids = new Set(readLocal());
            render();
            loadGuest();
            return;
        }
        const local = readLocal();
        const load = local.length
            ? call('POST', config.mergeUrl, { product_ids: local }).then((data) => {
                  if (data) writeLocal([]);
                  return data;
              })
            : call('GET', config.idsUrl);
        load.then((data) => {
            ids = new Set((data?.ids || []).map(Number));
            render();
        }).catch(() => {});
    };

    // Nút tim nằm trong thẻ <a> của thẻ sản phẩm: chặn điều hướng của link cha.
    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-vani-wishlist] [data-vani-wishlist-button]');
        if (!button) return;
        event.preventDefault();
        event.stopPropagation();
        if (!session) return;
        const productId = Number(button.closest('[data-vani-wishlist]').dataset.vaniWishlist);
        if (!session.signed_in) {
            const active = ids.has(productId);
            if (!active && ids.size >= MAX) {
                toast('full', { max: MAX });
                return;
            }
            active ? ids.delete(productId) : ids.add(productId);
            writeLocal([...ids]);
            render();
            loadGuest();
            toast(active ? 'removed' : 'added');
            return;
        }
        const active = ids.has(productId);
        (active ? request('DELETE', `${config.itemsUrl}/${productId}`) : request('POST', config.itemsUrl, { product_id: productId }))
            .then((json) => {
                ids = new Set((json?.data?.ids || []).map(Number));
                render();
                toast(active ? 'removed' : 'added');
            })
            .catch(failed);
    });

    // Trang yêu thích trong tài khoản: bỏ một mẫu rồi gỡ thẻ khỏi lưới (hết mẫu: tải lại để hiện trạng thái trống).
    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-vani-wishlist-remove]');
        if (!button || !session) return;
        if (!session.signed_in && guest) {
            ids.delete(Number(button.dataset.vaniWishlistRemove));
            writeLocal([...ids]);
            render();
            loadGuest();
            toast('removed');
            return;
        }
        if (!session.signed_in) return;
        event.preventDefault();
        button.disabled = true;
        request('DELETE', `${config.itemsUrl}/${button.dataset.vaniWishlistRemove}`)
            .then((json) => {
                ids = new Set((json?.data?.ids || []).map(Number));
                button.closest('[data-vani-wishlist-item]')?.remove();
                if (!document.querySelector('[data-vani-wishlist-item]')) window.location.reload();
                render();
                toast('removed');
            })
            .catch((error) => {
                button.disabled = false;
                failed(error);
            });
    });

    // Theme thay HTML không tải lại trang (lọc/phân trang danh sách, giỏ mini — vani-base 0.3.93): tô lại nút tim mới.
    document.addEventListener('vani:content-updated', () => session && render());
    if (window.vaniSession) start(window.vaniSession);
    document.addEventListener('vani:session', (event) => start(event.detail));
})();
