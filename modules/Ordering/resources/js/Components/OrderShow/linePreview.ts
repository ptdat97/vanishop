import { getJson, HttpError, postJson } from '@admin/http';
import { t } from '@admin/i18n';
import type { Option } from '@admin/types';
import { onUnmounted, ref, type Ref } from 'vue';

export type VariantMatch = { variant_id: number; sku: string; name: string };

/** Tìm SKU đang bán theo mã hoặc tên (thêm hàng, đổi mẫu). */
export async function searchVariants(orderUrl: string, term: string): Promise<Option[]> {
    if (term.trim().length < 2) return [];
    const { data } = await getJson<{ data: VariantMatch[] }>(`${orderUrl}/lines/variants`, { q: term.trim() });

    return data.map((item) => ({ value: `${item.variant_id}|${item.sku}|${item.name}`, label: `${item.sku} — ${item.name}` }));
}

export function matchOf(option: Option): VariantMatch {
    const [id, sku, ...name] = String(option.value).split('|');

    return { variant_id: Number(id), sku, name: name.join('|') };
}

/**
 * Số xem trước của một lần sửa hàng trên đơn, do server tính. Tính lại sau khi ngừng sửa; kết quả cũ bỏ ngay để không lưu theo
 * số đã lỗi thời, câu trả lời đến muộn của lần tính trước thì bỏ qua.
 */
export function useLinePreview<T>(request: () => { url: string; data: Record<string, unknown> } | null, onResult: (result: T) => void) {
    const preview = ref(null) as Ref<T | null>;
    const error = ref('');
    const calculating = ref(false);
    let timer: ReturnType<typeof setTimeout> | undefined;
    let latest = 0;

    function recalculate(delay = 300): void {
        clearTimeout(timer);
        const current = ++latest;
        const next = request();
        preview.value = null;
        error.value = '';
        calculating.value = next !== null;
        if (next === null) return;

        timer = setTimeout(async () => {
            try {
                const result = await postJson<T>(next.url, next.data);
                if (current !== latest) return;
                preview.value = result;
                onResult(result);
            } catch (failure) {
                if (current === latest) error.value = failure instanceof HttpError ? failure.message : t('ordering::admin.orders_show.add_lines_failed');
            } finally {
                if (current === latest) calculating.value = false;
            }
        }, delay);
    }

    onUnmounted(() => {
        clearTimeout(timer);
        latest++;
    });

    return { preview, error, calculating, recalculate };
}
