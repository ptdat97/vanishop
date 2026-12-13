// vani.storefront-extras — tương tác của khối (HTML render sẵn ở server; JS gắn tương tác).
(function () {
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Sản phẩm theo tab: HTML xếp dọc → JS chuyển thành tab.
    document.querySelectorAll('[data-extras-tabs]').forEach((block) => {
        const tabs = [...block.querySelectorAll('[data-extras-tab]')];
        const panels = [...block.querySelectorAll('[data-extras-panel]')];
        if (tabs.length < 2) return;
        block.querySelector('[data-extras-tablist]')?.classList.replace('hidden', 'flex');
        block.querySelectorAll('[data-extras-panel-title]').forEach((title) => (title.hidden = true));
        const select = (index) => {
            tabs.forEach((tab, i) => tab.setAttribute('aria-selected', i === index ? 'true' : 'false'));
            panels.forEach((panel, i) => (panel.hidden = i !== index));
        };
        tabs.forEach((tab, i) => tab.addEventListener('click', () => select(i)));
        select(0);
    });

    // Video hero: nút phát/dừng; "giảm chuyển động" → không tự phát.
    document.querySelectorAll('[data-extras-video]').forEach((video) => {
        const toggle = video.parentElement.querySelector('[data-extras-video-toggle]');
        const poster = video.parentElement.querySelector('[data-extras-video-poster]');
        if (poster) {
            video.addEventListener('playing', () => { poster.hidden = true; });
            if (!video.paused && video.currentTime > 0) poster.hidden = true;
        }
        const label = () => {
            if (toggle) toggle.textContent = video.paused ? toggle.dataset.labelPlay : toggle.dataset.labelPause;
        };
        if (reduceMotion && video.autoplay) {
            video.pause();
            video.removeAttribute('autoplay');
        }
        toggle?.addEventListener('click', () => {
            video.paused ? video.play().catch(() => {}) : video.pause();
        });
        video.addEventListener('play', label);
        video.addEventListener('pause', label);
        label();
    });
})();
