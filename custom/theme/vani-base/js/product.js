/** Giá trên thanh mua nhanh theo giá đang hiện của trang: đổi khi khách chọn biến thể, hoặc khi có giá thành viên. */
function mountShortcutPrice(target) {
    const price = document.querySelector('[data-product-price]');
    const member = document.querySelector('[data-vani-member-price]');
    if (!target || !price) return;
    const sync = () => {
        const shown = member && !member.hidden ? member : price.querySelector('[data-price]');
        target.textContent = shown?.textContent.replace(/\s+/g, ' ').trim() ?? '';
        target.hidden = target.textContent === '';
    };
    const observer = new MutationObserver(sync);
    [price, member].forEach((element) => {
        if (element) observer.observe(element, { attributes: true, attributeFilter: ['hidden'], characterData: true, childList: true, subtree: true });
    });
    sync();
}

export function mountProduct({ loadVendor, mountLightbox }) {
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    document.querySelectorAll('[data-product-gallery]').forEach((gallery) => {
        const slider = gallery.querySelector('[data-gallery-slider]');
        const track = slider?.querySelector('[data-gallery-track]');
        if (!track) return;

        const thumbs = [...gallery.querySelectorAll('[data-gallery-thumb]')];
        const thumbRail = gallery.querySelector('[data-gallery-thumbs]');
        const slides = [...track.querySelectorAll('[data-gallery-slide]')];
        const previous = slider.querySelector('[data-gallery-previous]');
        const next = slider.querySelector('[data-gallery-next]');
        const count = slider.querySelector('[data-gallery-position]');
        const total = slider.querySelector('[data-gallery-total]');
        const counter = slider.querySelector('[data-gallery-counter]');
        const placeholder = slider.querySelector('[data-gallery-placeholder]');
        // Chỉ số vị trí tính trong nhóm ảnh đang hiển thị.
        let visible = slides.filter((slide) => !slide.hidden);
        let current = 0;
        let frame;
        let lightbox;
        let loadingZoom = false;

        const highlight = (index, keepThumbVisible = true) => {
            current = index;
            if (previous) previous.disabled = index === 0;
            if (next) next.disabled = index === visible.length - 1;
            if (count) count.textContent = String(index + 1);
            const activeIndex = slides.indexOf(visible[index]);
            thumbs.forEach((thumb) => {
                const active = Number(thumb.dataset.index) === activeIndex;
                thumb.classList.toggle('border-primary', active);
                thumb.classList.toggle('border-slate-200', !active);
                thumb.setAttribute('aria-current', active ? 'true' : 'false');
                if (!active || !keepThumbVisible) return;
                const rail = thumb.parentElement;
                const bounds = rail.getBoundingClientRect();
                const image = thumb.getBoundingClientRect();
                // Di động: dải ngang dưới ảnh; desktop: cột dọc bên trái.
                if (image.left < bounds.left) rail.scrollBy({ left: image.left - bounds.left });
                if (image.right > bounds.right) rail.scrollBy({ left: image.right - bounds.right });
                if (image.top < bounds.top) rail.scrollBy({ top: image.top - bounds.top });
                if (image.bottom > bounds.bottom) rail.scrollBy({ top: image.bottom - bounds.bottom });
            });
        };
        const go = (index, animate = true) => {
            if (!visible[index]) return;
            const left = track.scrollLeft + visible[index].getBoundingClientRect().left - track.getBoundingClientRect().left;
            track.scrollTo({ left, behavior: animate && !motion.matches ? 'smooth' : 'instant' });
            if (!animate || motion.matches) highlight(index);
        };
        const goToSlide = (slide, animate = true) => {
            const index = visible.indexOf(slide);
            if (index !== -1) go(index, animate);
        };

        track.addEventListener('scroll', () => {
            if (frame) return;
            frame = requestAnimationFrame(() => {
                frame = undefined;
                const index = Math.max(0, Math.min(visible.length - 1, Math.round(track.scrollLeft / track.clientWidth)));
                if (index !== current) highlight(index);
            });
        }, { passive: true });
        previous?.addEventListener('click', () => go(current - 1, false));
        next?.addEventListener('click', () => go(current + 1, false));
        highlight(0, false);
        thumbs.forEach((thumb) => {
            const slide = slides[Number(thumb.dataset.index)];
            thumb.addEventListener('click', () => goToSlide(slide));
            // Rê chuột (chuột thật, không phải chạm) lên thumbnail: đổi ảnh lớn ngay, không trượt.
            thumb.addEventListener('pointerenter', (event) => {
                if (event.pointerType === 'mouse') goToSlide(slide, false);
            });
        });
        // Bộ chọn gửi danh sách ảnh cần hiện; danh sách rỗng sẽ hiện ảnh thay thế của cửa hàng.
        gallery.addEventListener('vani:gallery-filter', (event) => {
            const wanted = Array.isArray(event.detail?.indexes) ? event.detail.indexes : [];
            const shown = slides.filter((slide, index) => wanted.includes(index));
            if (shown.length === visible.length && shown.every((slide, index) => slide === visible[index])) return;
            visible = shown;
            if (placeholder) placeholder.hidden = visible.length > 0;
            slides.forEach((slide) => {
                slide.hidden = !visible.includes(slide);
                if (slide.hidden) slide.querySelector('video')?.pause();
            });
            thumbs.forEach((thumb) => {
                thumb.hidden = !visible.includes(slides[Number(thumb.dataset.index)]);
            });
            const single = visible.length < 2;
            [thumbRail, previous, next, counter].forEach((element) => {
                if (element) element.hidden = single;
            });
            if (total) total.textContent = String(visible.length);
            // Lightbox dựng lại theo bộ ảnh mới ở lần phóng to sau.
            lightbox?.destroy();
            lightbox = undefined;
            track.scrollTo({ left: 0, behavior: 'instant' });
            highlight(0, false);
        });

        slider.addEventListener('click', async (event) => {
            const link = event.target.closest('a[data-pswp-width]');
            if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || lightbox) return;
            event.preventDefault();
            if (loadingZoom) return;
            loadingZoom = true;
            try {
                const [PhotoSwipeLightbox, { default: PhotoSwipe }] = await Promise.all([loadVendor('photoswipe'), import('photoswipe')]);
                // Lightbox chỉ gồm ảnh (slide video không có liên kết phóng to — L24): đổi chỉ số giữa ảnh và slide.
                const zoomable = visible.filter((slide) => slide.querySelector('a[data-pswp-width]'));
                lightbox = mountLightbox(PhotoSwipeLightbox, slider, (index) => goToSlide(zoomable[index], false), PhotoSwipe, '[data-gallery-slide]:not([hidden]) a[data-pswp-width]');
                lightbox.options.returnFocus = false;
                lightbox.on('destroy', () => {
                    queueMicrotask(() => visible[current]?.querySelector('a[data-pswp-width]')?.focus({ preventScroll: true }));
                });
                const pointer = event.clientX || event.clientY ? { x: event.clientX, y: event.clientY } : undefined;
                lightbox.loadAndOpen(zoomable.indexOf(link.closest('[data-gallery-slide]')), { gallery: slider }, pointer);
            } catch {
                window.location.assign(link.href);
            } finally {
                loadingZoom = false;
            }
        });
    });

    const shortcut = document.querySelector('[data-pdp-shortcut]');
    const purchase = document.querySelector('[data-pdp-purchase]');
    if (shortcut && purchase && 'IntersectionObserver' in window) {
        const media = window.matchMedia('(width < 768px)');
        const footer = document.querySelector('.vani-site-footer');
        // Hiện khi nút mua nằm ngoài màn hình (chưa tới hoặc đã cuộn qua); tới chân trang thì ẩn để không che liên kết.
        const sync = () => {
            const rect = purchase.getBoundingClientRect();
            const purchaseVisible = rect.top < window.innerHeight && rect.bottom > 0;
            const footerVisible = footer !== null && footer.getBoundingClientRect().top < window.innerHeight;
            shortcut.hidden = !media.matches || purchaseVisible || footerVisible;
        };
        const observer = new IntersectionObserver(sync);
        observer.observe(purchase);
        if (footer) observer.observe(footer);
        mountShortcutPrice(shortcut.querySelector('[data-pdp-shortcut-price]'));
        media.addEventListener('change', sync);
        shortcut.querySelector('a')?.addEventListener('click', (event) => {
            event.preventDefault();
            const form = purchase.form;
            form?.scrollIntoView({ block: 'start' });
            form?.focus({ preventScroll: true });
            shortcut.hidden = true;
        });
        sync();
    }
}
