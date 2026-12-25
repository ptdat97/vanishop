import { computed, ref, type ComputedRef } from 'vue';

export type ProgressiveRows<T> = { rendered: ComputedRef<T[]>; hiddenCount: ComputedRef<number>; showMore: () => void; reset: () => void };

/**
 * Vẽ dần bảng dài: `step` dòng đầu, thêm `step` dòng mỗi lần `showMore()` (nối với `ShowMoreRows`). Dùng khi dòng có ô nhập,
 * cao không cố định nên không cuộn ảo được. `mustShow`: dòng luôn phải thấy (vd. đang có lỗi) — vẽ tới dòng cuối thoả điều kiện.
 */
export function useProgressiveRows<T>(rows: () => T[], step: number, mustShow?: (row: T) => boolean): ProgressiveRows<T> {
    const limit = ref(step);
    const end = computed(() => Math.max(limit.value, mustShow ? rows().reduce((last, row, index) => (mustShow(row) ? index + 1 : last), 0) : 0));

    return {
        rendered: computed(() => rows().slice(0, end.value)),
        hiddenCount: computed(() => Math.max(0, rows().length - end.value)),
        showMore: () => {
            limit.value = end.value + step;
        },
        reset: () => {
            limit.value = step;
        },
    };
}
