/** Dải trượt `[data-vani-rail]`: cuộn ngang của trình duyệt; JS chỉ thêm thanh tiến độ và nút trước/sau. */
export function mountRails(root = document) {
    root.querySelectorAll('[data-vani-rail]:not([data-rail-ready])').forEach((rail) => {
        const track = rail.querySelector('[data-rail-track]');
        const controls = rail.querySelector('[data-rail-controls]');
        if (!track || !controls) return;
        rail.dataset.railReady = '';
        const bar = controls.querySelector('[data-rail-progress]');
        const previous = controls.querySelector('[data-rail-previous]');
        const next = controls.querySelector('[data-rail-next]');
        let frame = 0;
        const sync = () => {
            frame = 0;
            const { scrollLeft, scrollWidth, clientWidth } = track;
            const hidden = scrollWidth - clientWidth;
            controls.hidden = hidden <= 1;
            bar.style.width = `${(clientWidth / scrollWidth) * 100}%`;
            bar.style.transform = `translateX(${(scrollLeft / clientWidth) * 100}%)`;
            previous.disabled = scrollLeft <= 1;
            next.disabled = scrollLeft >= hidden - 1;
        };
        const schedule = () => {
            frame ||= requestAnimationFrame(sync);
        };
        const step = (direction) => track.scrollBy({ left: direction * track.clientWidth * 0.8, behavior: 'smooth' });
        previous.addEventListener('click', () => step(-1));
        next.addEventListener('click', () => step(1));
        track.addEventListener('scroll', schedule, { passive: true });
        new ResizeObserver(schedule).observe(track);
    });
}
