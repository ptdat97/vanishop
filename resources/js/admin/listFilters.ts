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
