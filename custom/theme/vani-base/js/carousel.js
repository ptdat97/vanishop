/**
 * Trình chiếu từng khung `.vani-carousel` > `[data-carousel-track]` > các slide: cuộn ngang của trình duyệt (vuốt được, bắt điểm
 * bằng scroll-snap). JS thêm nút `[data-carousel-prev]`/`[data-carousel-next]` (hết thì quay vòng) và tự chuyển sau
 * `data-interval` giây (0 = không). Dừng tự chuyển khi rê chuột, focus, ẩn tab hoặc khách bật "giảm chuyển động".
 */
export function mountCarousels(root = document) {
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    root.querySelectorAll('.vani-carousel:not([data-carousel-ready])').forEach((carousel) => {
        const track = carousel.querySelector('[data-carousel-track]');
        const count = track?.children.length ?? 0;
        if (count < 2) return;
        carousel.dataset.carouselReady = '';
        const interval = reduceMotion ? 0 : Number(carousel.dataset.interval ?? 0) * 1000;
        let timer = 0;
        const at = (index) => (index + count) % count;
        const current = () => Math.round(track.scrollLeft / track.clientWidth);
        const go = (step) => track.scrollTo({ left: at(current() + step) * track.clientWidth, behavior: reduceMotion ? 'instant' : 'smooth' });
        // Ảnh lười trong khung cuộn chỉ tải khi đã lộ ra: tải trước hai slide kề để lúc chuyển không trống ảnh.
        const settle = () => {
            clearTimeout(timer);
            [1, -1].forEach((step) => track.children[at(current() + step)].querySelectorAll('img').forEach((image) => (image.loading = 'eager')));
            if (interval && !document.hidden && !carousel.matches(':hover, :focus-within')) timer = setTimeout(() => go(1), interval);
        };
        carousel.querySelector('[data-carousel-prev]')?.addEventListener('click', () => go(-1));
        carousel.querySelector('[data-carousel-next]')?.addEventListener('click', () => go(1));
        let settling = 0;
        track.addEventListener('scroll', () => {
            clearTimeout(timer);
            clearTimeout(settling);
            settling = setTimeout(settle, 150);
        }, { passive: true });
        ['mouseenter', 'mouseleave', 'focusin'].forEach((type) => carousel.addEventListener(type, settle));
        carousel.addEventListener('focusout', () => queueMicrotask(settle));
        document.addEventListener('visibilitychange', settle);
        // Slide đầu là ảnh lớn nhất trang: chờ trang tải xong mới tải ảnh kề.
        if (document.readyState === 'complete') settle();
        else window.addEventListener('load', settle, { once: true });
    });
}
