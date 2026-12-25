import { onBeforeUnmount, onMounted } from 'vue';

export const REFRESH_EVERY_MS = 60_000;
/** Không chạm vào trang quá lâu thì ngừng tải lại: yêu cầu tự động không được giữ phiên Admin sống mãi (security §2). */
export const PAUSE_AFTER_MS = 5 * 60_000;

export type RefreshClock = { visible: boolean; now: number; lastActivity: number; lastRefresh: number };

/** Đến lúc tải lại: trang đang hiện, nhân viên còn dùng trang, đủ một nhịp từ lần trước. */
export function refreshDue(clock: RefreshClock): boolean {
    return clock.visible && clock.now - clock.lastActivity < PAUSE_AFTER_MS && clock.now - clock.lastRefresh >= REFRESH_EVERY_MS;
}

/**
 * Gọi `refresh` mỗi phút khi nhân viên còn dùng trang; quay lại tab hoặc chạm vào trang sau lúc nghỉ thì gọi ngay nếu số
 * liệu đã cũ quá một nhịp.
 */
export function useAutoRefresh(refresh: () => void): void {
    const events = ['pointerdown', 'pointermove', 'keydown', 'scroll'] as const;
    let lastActivity = Date.now();
    let lastRefresh = Date.now();
    let timer: number | undefined;

    function check(): void {
        const now = Date.now();
        if (refreshDue({ visible: !document.hidden, now, lastActivity, lastRefresh })) {
            lastRefresh = now;
            refresh();
        }
    }
    function touch(): void {
        lastActivity = Date.now();
        check();
    }
    function onVisibility(): void {
        if (!document.hidden) touch();
    }

    onMounted(() => {
        timer = window.setInterval(check, 5_000);
        events.forEach((event) => window.addEventListener(event, touch, { passive: true }));
        document.addEventListener('visibilitychange', onVisibility);
    });
    onBeforeUnmount(() => {
        window.clearInterval(timer);
        events.forEach((event) => window.removeEventListener(event, touch));
        document.removeEventListener('visibilitychange', onVisibility);
    });
}
