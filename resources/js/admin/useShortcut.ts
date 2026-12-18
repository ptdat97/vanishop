import { onBeforeUnmount, shallowReactive } from 'vue';
import { allowedInTarget, isMacPlatform, matchesCombo, parseCombo, type ShortcutCombo } from './shortcuts';

export type ShortcutGroup = 'general' | 'page';

export interface RegisteredShortcut {
    id: number;
    combo: string;
    label: string;
    group: ShortcutGroup;
    parsed: ShortcutCombo;
    /** Vẫn chạy khi đang mở hộp thoại (mặc định: không — phím tắt của trang không tác động trang nền). */
    inDialogs: boolean;
    handler: (event: KeyboardEvent) => void;
}

/** Phím tắt đang có hiệu lực (bảng "Phím tắt" đọc danh sách này). Đăng ký sau được ưu tiên khi trùng tổ hợp. */
export const shortcuts = shallowReactive<RegisteredShortcut[]>([]);

let sequence = 0;
let installed = false;

export function isMac(): boolean {
    if (typeof navigator === 'undefined') return false;
    const platform = (navigator as Navigator & { userAgentData?: { platform?: string } }).userAgentData?.platform ?? navigator.platform ?? '';

    return isMacPlatform(platform);
}

/** Có hộp thoại đang hiện (Reka hoặc `Dialog` của Admin; hộp giữ trong DOM nhưng đang ẩn không tính). */
function dialogOpen(): boolean {
    return [...document.querySelectorAll('[role="dialog"], [role="alertdialog"]')].some(
        (element) => (element.getAttribute('aria-modal') === 'true' || element.getAttribute('data-state') === 'open') && element.getClientRects().length > 0,
    );
}

function install(): void {
    if (installed || typeof window === 'undefined') return;
    installed = true;
    const mac = isMac();

    window.addEventListener('keydown', (event) => {
        if (event.defaultPrevented || event.isComposing || event.repeat) return;
        for (const shortcut of [...shortcuts].reverse()) {
            if (!matchesCombo(event, shortcut.parsed, mac) || !allowedInTarget(event, shortcut.parsed)) continue;
            if (!shortcut.inDialogs && dialogOpen()) {
                // Phím của trang không chạy khi có hộp thoại, nhưng vẫn chặn việc mặc định của trình duyệt (Ctrl/⌘ + S "Lưu trang").
                if (shortcut.parsed.mod) event.preventDefault();
                continue;
            }
            event.preventDefault();
            shortcut.handler(event);
            return;
        }
    });
}

/**
 * Gắn phím tắt trong vòng đời component (gỡ khi component bị huỷ). `combo` theo `@admin/shortcuts` (`mod+k`, `n`, `?`…).
 */
export function useShortcut(combo: string, handler: (event: KeyboardEvent) => void, options: { label: string; group?: ShortcutGroup; inDialogs?: boolean }): void {
    install();
    const entry: RegisteredShortcut = { id: ++sequence, combo, label: options.label, group: options.group ?? 'page', parsed: parseCombo(combo), inDialogs: options.inDialogs ?? false, handler };
    shortcuts.push(entry);
    onBeforeUnmount(() => {
        const index = shortcuts.findIndex((shortcut) => shortcut.id === entry.id);
        if (index >= 0) shortcuts.splice(index, 1);
    });
}
