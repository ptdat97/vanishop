/** Thẻ sản phẩm: ô màu đổi ảnh và link sang đúng màu; nút thêm nhanh tải biểu mẫu mua của trang sản phẩm khi bấm. */
export function mountProductCards(services) {
    document.addEventListener('click', (event) => {
        const swatch = event.target.closest?.('[data-vani-swatch]');
        if (swatch) {
            pickColor(swatch);
            return;
        }
        const opener = event.target.closest?.('[data-vani-quick-add]');
        if (!opener) return;
        const link = opener.closest('.vani-product-card').querySelector('.vani-product-card-link');
        import('./quick-add.js')
            .then(({ openQuickAdd }) => openQuickAdd(link.href, services))
            .catch(() => window.location.assign(link.href));
    });
}

function pickColor(swatch) {
    const card = swatch.closest('.vani-product-card');
    card.querySelectorAll('[data-vani-swatch]').forEach((item) => item.setAttribute('aria-pressed', String(item === swatch)));
    const link = card.querySelector('.vani-product-card-link');
    const url = new URL(link.href);
    if (swatch.dataset.sku) url.searchParams.set('sku', swatch.dataset.sku);
    else url.searchParams.delete('sku');
    link.href = url.href;

    const image = card.querySelector('.vani-product-card-media > img');
    if (!image || !swatch.dataset.image) return;
    // Lớp ảnh khi rê chuột thuộc màu mặc định: bỏ đi để không hiện nhầm màu.
    card.querySelector('[data-vani-card-hover]')?.remove();
    image.removeAttribute('srcset');
    image.removeAttribute('sizes');
    image.src = swatch.dataset.image;
}
