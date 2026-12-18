import { router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch, type ComputedRef, type Ref } from 'vue';
import { hasFilters, NOT_FILTERS, restoreListUrl } from './listFilters';

export { hasFilters } from './listFilters';

/** Trạng thái sắp xếp của danh sách (DataTable `:sort`, server `ListSort`). */
export interface ListSortState {
    key: string;
    direction: 'asc' | 'desc';
}

/** Bấm tiêu đề cột: chưa sắp → tăng dần → giảm dần → về thứ tự mặc định (`null`). */
export function nextSort(current: ListSortState | null | undefined, key: string): ListSortState | null {
    if (current?.key !== key) return { key, direction: 'asc' };
    return current.direction === 'asc' ? { key, direction: 'desc' } : null;
}

type QueryValue = string | number | boolean | null | undefined | QueryValue[] | { [key: string]: QueryValue };

/** Bỏ giá trị rỗng khỏi query (URL gọn, server nhận mặc định); `page` 1 cũng bỏ. */
export function cleanQuery(query: Record<string, QueryValue>): Record<string, QueryValue> {
    const result: Record<string, QueryValue> = {};
    for (const [key, value] of Object.entries(query)) {
        if (value === null || value === undefined || value === '' || (key === 'page' && Number(value) <= 1)) continue;
        if (Array.isArray(value) && value.length === 0) continue;
        if (typeof value === 'object' && !Array.isArray(value)) {
            const nested = cleanQuery(value);
            if (Object.keys(nested).length) result[key] = nested;
            continue;
        }
        result[key] = value;
    }

    return result;
}

const LIST_URL_KEY = 'vani.admin.list:';
const pathOf = (url: string): string => new URL(url, window.location.origin).pathname;

/** Lưu URL (kèm bộ lọc) của danh sách đang xem, trong phiên của tab — mũi tên quay lại ở trang chi tiết dùng lại (L99). */
function rememberListUrl(url: string): void {
    try {
        window.sessionStorage.setItem(LIST_URL_KEY + pathOf(url), url);
    } catch {
        // sessionStorage bị chặn: quay lại về danh sách không bộ lọc.
    }
}

/** `PageHeader :back-url`: URL danh sách kèm bộ lọc nhân viên vừa xem (nếu `backUrl` chưa có query). */
export function rememberedListUrl(backUrl: string): string {
    if (typeof window === 'undefined') return backUrl;
    try {
        return restoreListUrl(backUrl, window.sessionStorage.getItem(LIST_URL_KEY + pathOf(backUrl)));
    } catch {
        return backUrl;
    }
}

export interface ListQueryOptions {
    /** Khoá query giữ nguyên khi xoá bộ lọc và không tính là bộ lọc (vd. tab trạng thái của màn hình). */
    keep?: string[];
    /**
     * Chỉ tải lại các prop này khi lọc/xoá bộ lọc (trang có phần khác không đổi, vd. sổ điểm dưới bảng cấu hình — L102). Lúc
     * này trạng thái trang được giữ cả khi xoá bộ lọc: trang tự đồng bộ ô lọc theo prop `filters` mới (watch).
     */
    only?: string[];
}

export interface ListQuery {
    loading: Ref<boolean>;
    /** Danh sách đang lọc (URL có bộ lọc) — DataTable `:list` dùng để hiện "không có kết quả khớp bộ lọc". */
    filtered: ComputedRef<boolean>;
    /** Bỏ mọi bộ lọc, giữ sắp xếp/số dòng/`keep`; tải lại trang để ô lọc về trống. */
    clear: () => void;
    /** Tải lại danh sách với query mới; đổi bộ lọc/sắp xếp mà không truyền `page` → về trang 1. */
    visit: (query: Record<string, QueryValue>) => void;
    /** Query cho DataTable `@sort`: gộp `sort`/`direction` vào query hiện tại của trang. */
    sortQuery: (sort: ListSortState | null) => { sort?: string; direction?: string };
}

/**
 * Điều hướng danh sách Admin (lọc, sắp xếp, phân trang ở server) — giữ trạng thái trang, vị trí cuộn, thay lịch sử:
 *   const list = useListQuery(() => props.baseUrl);
 *   const search = (page = 1) => list.visit({ q: q.value, status: status.value, ...list.sortQuery(props.sort), page });
 *   <DataTable :sort="sort" :list="list" @sort="(next) => list.visit({ …bộ lọc, ...list.sortQuery(next) })" />
 */
export function useListQuery(url: () => string, options: ListQueryOptions = {}): ListQuery {
    const loading = ref(false);
    const page = usePage();
    const search = computed(() => (page.url.includes('?') ? page.url.slice(page.url.indexOf('?')) : ''));
    if (typeof window !== 'undefined') {
        watch(() => page.url, rememberListUrl, { immediate: true });
    }

    return {
        loading,
        filtered: computed(() => hasFilters(search.value, options.keep)),
        clear() {
            const kept: Record<string, string> = {};
            for (const [key, value] of new URLSearchParams(search.value.slice(1))) {
                if ([...NOT_FILTERS, ...(options.keep ?? [])].includes(key) && key !== 'page') {
                    kept[key] = value;
                }
            }
            router.get(url(), kept, {
                ...(options.only ? { only: options.only, preserveState: true } : {}),
                preserveScroll: true,
                replace: true,
                onStart: () => (loading.value = true),
                onFinish: () => (loading.value = false),
            });
        },
        visit(query) {
            router.get(url(), cleanQuery(query) as Record<string, string>, {
                ...(options.only ? { only: options.only } : {}),
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => (loading.value = true),
                onFinish: () => (loading.value = false),
            });
        },
        sortQuery: (sort) => (sort ? { sort: sort.key, direction: sort.direction } : {}),
    };
}
