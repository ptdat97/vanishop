<?php

/*
| Dùng chung cho test giao diện di động của Core và plugin (custom/plugin/tests/Browser). File hỗ trợ, nạp bằng require_once.
*/

/**
 * Số đo của trang đang mở: cuộn ngang (px), JS/CSS đã tải (KB, chưa nén), ảnh thiếu width/height, ảnh chính lazy và phần tử
 * đang chờ hiệu ứng nằm trong màn hình đầu, ô nhập có chữ dưới 16px (iPhone tự phóng to trang khi chạm vào).
 *
 * @return array{overflow: int, js_kb: int, css_kb: int, unsized: list<string>, lazy_first_screen: list<string>, hidden_first_screen: int, zoom_on_tap: list<string>}
 */
function mobilePageMetrics(mixed $page): array
{
    return $page->script(<<<'JS'
        () => {
            const resources = performance.getEntriesByType('resource');
            const kb = (suffix) => Math.round(resources.filter((r) => new URL(r.name).pathname.endsWith(suffix)).reduce((sum, r) => sum + r.decodedBodySize, 0) / 1024);
            const inFirstScreen = (el) => {
                const rect = el.getBoundingClientRect();
                const clip = el.closest('[data-gallery-track]')?.getBoundingClientRect();
                const left = Math.max(0, rect.left, clip?.left ?? 0);
                const right = Math.min(window.innerWidth, rect.right, clip?.right ?? window.innerWidth);
                return right > left && rect.top < window.innerHeight && rect.bottom > 0;
            };
            const images = [...document.images];
            return {
                overflow: document.documentElement.scrollWidth - window.innerWidth,
                js_kb: kb('.js'),
                css_kb: kb('.css'),
                unsized: images.filter((img) => !(img.getAttribute('width') && img.getAttribute('height'))).map((img) => img.src),
                lazy_first_screen: images.filter((img) => img.loading === 'lazy' && !img.closest('[data-gallery-thumbs], [data-vani-card-hover]') && inFirstScreen(img)).map((img) => img.src),
                hidden_first_screen: [...document.querySelectorAll('[data-vani-motion-pending]')].filter(inFirstScreen).length,
                zoom_on_tap: [...document.querySelectorAll('input:not([type="hidden"], [type="checkbox"], [type="radio"]), select, textarea')]
                    .filter((el) => parseFloat(getComputedStyle(el).fontSize) < 16).map((el) => el.id || el.name),
            };
        }
    JS);
}
