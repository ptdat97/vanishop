import { reactive } from 'vue';

/** Mục bị bỏ qua của một thao tác hàng loạt (server: `Modules\Shared\Http\BulkResult`). */
export type SkippedItem = { label: string; reason: string; url: string | null };
export type BulkResult = { message: string; skipped: SkippedItem[] };

/** Ở cấp module: layout mount lại sau redirect vẫn giữ hộp kết quả đang mở. */
export const bulkResultState = reactive<{ current: BulkResult | null }>({ current: null });

/** Gom theo lý do, giữ thứ tự xuất hiện: 50 đơn cùng một lý do chỉ đọc lý do một lần. */
export function groupSkipped(skipped: SkippedItem[]): { reason: string; items: SkippedItem[] }[] {
    const groups = new Map<string, SkippedItem[]>();
    for (const item of skipped) {
        groups.set(item.reason, [...(groups.get(item.reason) ?? []), item]);
    }
    return [...groups].map(([reason, items]) => ({ reason, items }));
}
