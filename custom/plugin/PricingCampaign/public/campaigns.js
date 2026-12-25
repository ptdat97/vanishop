/*
 * vani.pricing-campaign: đếm ngược ([data-vani-countdown] = mốc ISO) và số suất còn lại ở trang sản phẩm (đọc API không cache,
 * vì HTML trang có thể nằm trong cache trang); trang khuyến mãi: đổi cách sắp xếp thì gửi form. Gắn một lần cho cả trang.
 */
(() => {
    if (window.vaniPricingCampaign) {
        return;
    }
    window.vaniPricingCampaign = true;
    const script = document.querySelector('script[data-vani-campaign-script]');
    let units = { d: 'd', h: 'h', m: 'm', s: 's' };
    try {
        units = { ...units, ...JSON.parse(script?.dataset.units ?? '{}') };
    } catch {
        // giữ mặc định
    }

    // Request qua theme (window.vani.request: CSRF, ngôn ngữ, lỗi thống nhất); theme không có → lỗi, chỗ gọi tự bỏ qua.
    const request = window.vani?.request ?? (() => Promise.reject(new Error('window.vani.request')));
    const pad = (value) => String(value).padStart(2, '0');

    const tick = () => {
        document.querySelectorAll('[data-vani-countdown]').forEach((element) => {
            const left = Math.max(0, Math.floor((Date.parse(element.dataset.vaniCountdown) - Date.now()) / 1000));
            const days = Math.floor(left / 86400);
            const time = { d: pad(days), h: pad(Math.floor((left % 86400) / 3600)), m: pad(Math.floor((left % 3600) / 60)), s: pad(left % 60) };
            const boxes = element.querySelectorAll('[data-unit]');
            // Dạng ô: mỗi đơn vị một phần tử; còn lại là một dòng chữ.
            const parts = boxes.length > 0
                ? [...boxes].map((box) => [box, time[box.dataset.unit]])
                : [[element, `${days > 0 ? `${days} ${units.d} ` : ''}${time.h}:${time.m}:${time.s}`]];
            parts.forEach(([target, text]) => {
                if (target.textContent !== text) {
                    target.textContent = text;
                }
            });
        });
    };
    document.querySelector('[data-vani-campaign-sort]')?.addEventListener('change', (event) => event.target.form.submit());
    tick();
    setInterval(tick, 1000);

    document.querySelectorAll('[data-vani-campaign-offer][data-live-url]').forEach((box) => {
        request('GET', box.dataset.liveUrl)
            .then((json) => {
                const offer = json?.data;
                const remaining = box.querySelector('[data-vani-campaign-remaining]');
                if (!offer?.running || offer.remaining === null || !remaining) {
                    return;
                }
                remaining.textContent = offer.remaining === 0 ? script.dataset.soldOut : script.dataset.remaining.replace(':count', offer.remaining);
                const bar = box.querySelector('[data-vani-campaign-progress]');
                if (bar && offer.sold_percent !== null) {
                    bar.style.width = `${offer.sold_percent}%`;
                    bar.parentElement.setAttribute('aria-valuenow', offer.sold_percent);
                }
            })
            .catch(() => {});
    });
})();
