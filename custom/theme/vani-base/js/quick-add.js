/**
 * Ngăn "Thêm nhanh": lấy biểu mẫu mua từ chính trang sản phẩm nên tồn, giới hạn số lượng, thị trường và quyền mua theo đúng
 * trang đó. Không tải được thì mở trang sản phẩm.
 */
const ID_REFERENCES = ['for', 'aria-controls', 'aria-describedby', 'aria-labelledby'];
let latest = 0;

/** Trang đang mở có thể cũng là trang sản phẩm: đổi id để không trùng. */
function prefixIds(root) {
    root.querySelectorAll('[id]').forEach((element) => { element.id = `quick-${element.id}`; });
    for (const attribute of ID_REFERENCES) {
        root.querySelectorAll(`[${attribute}]`).forEach((element) => {
            element.setAttribute(attribute, element.getAttribute(attribute).split(' ').map((id) => `quick-${id}`).join(' '));
        });
    }
}

export async function openQuickAdd(url, { request, mountVariantPickers, mountProductCart }) {
    const dialog = document.getElementById('vani-quick-add');
    const body = dialog.querySelector('[data-quick-add-body]');
    const content = body.querySelector('[data-quick-add-content]');
    const ticket = ++latest;
    content.replaceChildren();
    body.setAttribute('aria-busy', 'true');
    if (!dialog.open) dialog.showModal();

    let page;
    try {
        page = new DOMParser().parseFromString(await request('GET', url, null, { as: 'text' }), 'text/html');
    } catch {
        if (ticket === latest && dialog.open) window.location.assign(url);
        return;
    }
    if (ticket !== latest || !dialog.open) return;
    const form = page.querySelector('form[data-variant-form]');
    if (!form) {
        window.location.assign(url);
        return;
    }

    // Nút và hộp thoại plugin chèn trong biểu mẫu cần mã của trang sản phẩm: chỉ giữ phần chữ.
    form.querySelectorAll('.vani-slot :is(button, dialog, script), [data-slot] :is(button, dialog, script)').forEach((element) => element.remove());
    const view = document.getElementById('vani-quick-add-template').content.cloneNode(true);
    const media = view.querySelector('[data-quick-add-media]');
    const images = [...page.querySelectorAll('[data-gallery-slide]')].map((slide) => slide.querySelector('img')?.getAttribute('src'));
    const show = (source) => {
        if (source) media.querySelector('img').src = source;
    };
    show(page.querySelector('[data-gallery-main]')?.getAttribute('src') ?? images.find(Boolean));
    media.addEventListener('vani:gallery-filter', (event) => show(images[event.detail.indexes[0]]));
    const link = view.querySelector('[data-quick-add-link]');
    link.href = url;
    view.querySelector('[data-quick-add-name]').textContent = page.querySelector('.vani-product-title')?.textContent ?? '';
    const price = page.querySelector('[data-product-price]');
    if (price) view.querySelector('[data-product-price]').innerHTML = price.innerHTML; // HTML do Blade của chính cửa hàng render (đã escape).
    const range = page.querySelector('[data-variant-range-price]');
    const contents = page.querySelector('[data-set-contents]');
    view.querySelector('[data-quick-add-form]').append(...[range, contents, form].filter(Boolean));
    prefixIds(view.querySelector('[data-quick-add-form]'));
    content.append(document.adoptNode(view));
    body.setAttribute('aria-busy', 'false');

    mountVariantPickers(content);
    mountProductCart(content);
    document.dispatchEvent(new CustomEvent('vani:content-updated', { detail: { element: content } }));
}
