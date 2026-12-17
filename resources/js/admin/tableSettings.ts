/**
 * Cài đặt bảng danh sách của từng nhân viên trên trình duyệt này (localStorage, khoá theo id nhân viên): cột đang ẩn
 * theo từng bảng và mật độ dòng dùng chung mọi bảng. Không lưu được (chế độ riêng tư) thì vẫn chạy trong phiên.
 */
export type TableDensity = 'comfortable' | 'compact';

export type SettingsStorage = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>;

export type HideableColumn = { key: string; hidden?: boolean; hideable?: boolean };

const PREFIX = 'vani.admin.table';

export function columnsKey(staffId: number | null, tableId: string): string {
    return `${PREFIX}.${staffId ?? 0}.columns.${tableId}`;
}

export function densityKey(staffId: number | null): string {
    return `${PREFIX}.${staffId ?? 0}.density`;
}

/** Cột ẩn được: không phải cột đầu (nhận diện dòng), không phải cột thao tác, không khai `hideable: false`. */
export function canHide(column: HideableColumn, index: number): boolean {
    return index > 0 && column.key !== 'actions' && column.hideable !== false;
}

/**
 * Cột đang ẩn: lựa chọn đã lưu, chưa lưu thì theo `hidden` của cột. Bỏ khoá không còn là cột ẩn được (trang đổi cột).
 */
export function readHidden(storage: SettingsStorage | null, key: string, columns: HideableColumn[]): string[] {
    const hideable = new Set(columns.filter(canHide).map((column) => column.key));
    const defaults = columns.filter((column, index) => canHide(column, index) && column.hidden).map((column) => column.key);
    try {
        const stored: unknown = JSON.parse(storage?.getItem(key) ?? 'null');
        if (!Array.isArray(stored)) return defaults;

        return stored.filter((value): value is string => typeof value === 'string' && hideable.has(value));
    } catch {
        return defaults;
    }
}

/** Lưu cột ẩn; trùng mặc định thì xoá khoá (cột mới trang thêm sau vẫn theo mặc định). */
export function writeHidden(storage: SettingsStorage | null, key: string, hidden: string[], columns: HideableColumn[]): void {
    const defaults = columns.filter((column, index) => canHide(column, index) && column.hidden).map((column) => column.key);
    const same = hidden.length === defaults.length && defaults.every((value) => hidden.includes(value));
    try {
        if (same) {
            storage?.removeItem(key);
        } else {
            storage?.setItem(key, JSON.stringify(hidden));
        }
    } catch {
        // Không lưu được — giữ trong phiên.
    }
}

export function readDensity(storage: SettingsStorage | null, key: string): TableDensity {
    try {
        return storage?.getItem(key) === 'compact' ? 'compact' : 'comfortable';
    } catch {
        return 'comfortable';
    }
}

export function writeDensity(storage: SettingsStorage | null, key: string, density: TableDensity): void {
    try {
        if (density === 'comfortable') {
            storage?.removeItem(key);
        } else {
            storage?.setItem(key, density);
        }
    } catch {
        // Không lưu được — giữ trong phiên.
    }
}

export function browserStorage(): SettingsStorage | null {
    try {
        return typeof window === 'undefined' ? null : window.localStorage;
    } catch {
        return null;
    }
}
