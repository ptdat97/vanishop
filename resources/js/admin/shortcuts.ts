/**
 * Phím tắt của Admin — phần thuần (không Vue), kiểm thử bằng `npm run test:admin`.
 *
 * Tổ hợp viết `mod+k`, `mod+s`, `mod+enter`, `shift+/`, `n`: `mod` = ⌘ trên macOS, Ctrl ở hệ khác. Phím không có `mod`/`alt`
 * không chạy khi đang gõ trong ô nhập (để gõ chữ bình thường).
 */
export type ShortcutCombo = { mod: boolean; shift: boolean; alt: boolean; key: string };

export type KeyEventLike = { key: string; metaKey: boolean; ctrlKey: boolean; shiftKey: boolean; altKey: boolean; target: unknown };

export function parseCombo(combo: string): ShortcutCombo {
    const parts = combo.toLowerCase().split('+');
    const key = parts.pop() ?? '';

    return { mod: parts.includes('mod'), shift: parts.includes('shift'), alt: parts.includes('alt'), key };
}

export function isMacPlatform(platform: string): boolean {
    return /mac|iphone|ipad|ipod/i.test(platform);
}

/** Ô đang nhận chữ (input chữ, textarea, select, vùng soạn thảo) — phím đơn không được chặn ở đây. */
export function isEditableTarget(target: unknown): boolean {
    if (typeof target !== 'object' || target === null) return false;
    const element = target as { tagName?: string; isContentEditable?: boolean; type?: string };
    const tag = (element.tagName ?? '').toUpperCase();
    if (element.isContentEditable) return true;
    if (tag === 'TEXTAREA' || tag === 'SELECT') return true;

    return tag === 'INPUT' && !['checkbox', 'radio', 'button', 'submit', 'reset', 'range', 'color', 'file'].includes((element.type ?? 'text').toLowerCase());
}

export function matchesCombo(event: KeyEventLike, combo: ShortcutCombo, mac: boolean): boolean {
    const mod = mac ? event.metaKey : event.ctrlKey;
    const otherMod = mac ? event.ctrlKey : event.metaKey;
    if (mod !== combo.mod || otherMod || event.altKey !== combo.alt) return false;
    // `?` = Shift + / trên bàn phím Mỹ: so theo ký tự gõ ra, không bắt buộc Shift.
    if (combo.key.length === 1 && !/[a-z0-9]/.test(combo.key)) return event.key === combo.key;
    if (event.shiftKey !== combo.shift) return false;

    return event.key.toLowerCase() === combo.key;
}

/** Phím đơn (không mod/alt) bỏ qua khi đang gõ trong ô nhập. */
export function allowedInTarget(event: KeyEventLike, combo: ShortcutCombo): boolean {
    return combo.mod || combo.alt || !isEditableTarget(event.target);
}

/** Nhãn hiển thị: `mod+k` → `⌘K` (macOS) / `Ctrl+K`. */
export function comboLabel(combo: string, mac: boolean): string {
    const { mod, shift, alt, key } = parseCombo(combo);
    const names: Record<string, string> = { enter: '↵', escape: 'Esc', arrowup: '↑', arrowdown: '↓' };
    const keyName = names[key] ?? key.toUpperCase();
    const parts = [mod ? (mac ? '⌘' : 'Ctrl') : '', alt ? (mac ? '⌥' : 'Alt') : '', shift ? (mac ? '⇧' : 'Shift') : '', keyName].filter(Boolean);

    return mac ? parts.join('') : parts.join('+');
}
