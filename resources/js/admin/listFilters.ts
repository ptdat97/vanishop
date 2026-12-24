/** Khoá query không phải bộ lọc: phân trang, số dòng, sắp xếp. */
export const NOT_FILTERS = ['page', 'per_page', 'sort', 'direction'];

/** URL đang xem có bộ lọc nào (bỏ qua phân trang, sắp xếp và `keep`) — tách riêng để test. */
export function hasFilters(search: string, keep: string[] = []): boolean {
    const params = new URLSearchParams(search.startsWith('?') ? search.slice(1) : search);
    let found = false;
    params.forEach((value, key) => {
        const name = key.replace(/\[.*$/, '');
        if (value !== '' && !NOT_FILTERS.includes(name) && !keep.includes(name)) {
            found = true;
        }
    });

    return found;
}

/** Khoá query không thuộc bộ lọc lưu sẵn: phân trang và trạng thái nhất thời của trang (hộp nhập file, lượt nhập đang chạy). */
const NOT_SAVED = ['page', 'per_page', 'import', 'import_run'];

/** Query string để lưu hoặc so bộ lọc: bỏ giá trị rỗng và `NOT_SAVED`, xếp theo khoá nên hai URL cùng bộ lọc cho cùng chuỗi. */
export function savedQuery(search: string): string {
    const entries: string[][] = [];
    new URLSearchParams(search).forEach((value, key) => {
        if (value !== '' && !NOT_SAVED.includes(key)) entries.push([key, value]);
    });

    return new URLSearchParams(entries.sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0))).toString();
}

/** Một bộ lọc đang áp, hiện dạng chip "Nhãn: giá trị" trên `ListFilterBar` (bấm × để bỏ). */
export interface FilterChip {
    key: string;
    label: string;
    value: string;
}

type ChipOptions = Record<string, string> | ReadonlyArray<{ value: unknown; label: string }>;

/**
 * Chip cho các bộ lọc đang áp (bỏ giá trị rỗng/null); `options` đổi mã → nhãn hiển thị (bảng nhãn hoặc danh sách lựa chọn).
 * Nên truyền giá trị server đã áp (props), không phải ô đang gõ chưa gửi.
 */
export function filterChips(entries: ReadonlyArray<{ key: string; label: string; value: unknown; options?: ChipOptions }>): FilterChip[] {
    return entries.flatMap(({ key, label, value, options }) => {
        if (value === null || value === undefined || value === '' || value === false) return [];
        const code = String(value);
        const display = Array.isArray(options)
            ? (options.find((option) => String(option.value) === code)?.label ?? code)
            : ((options as Record<string, string> | undefined)?.[code] ?? code);

        return [{ key, label, value: display }];
    });
}

/** Chip cho bộ lọc plugin (`ExtensionFilters`): khoá `ext.<khoá bộ lọc>`. */
export function extensionChips(filters: ReadonlyArray<{ key: string; label: string; options: Record<string, string> }>, values: Record<string, string | undefined>): FilterChip[] {
    return filterChips(filters.map((filter) => ({ key: `ext.${filter.key}`, label: filter.label, value: values[filter.key], options: filter.options })));
}

/**
 * Mũi tên quay lại ở trang chi tiết: `backUrl` không kèm query mà danh sách đó vừa được xem với bộ lọc → trả URL có bộ lọc.
 * `remembered` là URL danh sách đã lưu (đường dẫn + query).
 */
export function restoreListUrl(backUrl: string, remembered: string | null): string {
    if (remembered === null || backUrl.includes('?')) return backUrl;
    const path = (url: string): string => {
        try {
            return new URL(url, 'http://local').pathname;
        } catch {
            return url;
        }
    };
    const query = remembered.includes('?') ? remembered.slice(remembered.indexOf('?')) : '';

    return query !== '' && path(remembered) === path(backUrl) ? `${backUrl}${query}` : backUrl;
}
