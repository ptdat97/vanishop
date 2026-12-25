import { onBeforeUnmount, ref, watch, type Ref } from 'vue';

/** Đếm lùi từng giây từ số giây server trả; đếm lại khi `source` đổi (mỗi lần server trả props mới). */
export function useCountdown(source: () => { seconds: number } | null): Ref<number> {
    const left = ref(0);
    let timer: ReturnType<typeof setInterval> | undefined;

    watch(
        source,
        (value) => {
            clearInterval(timer);
            // Tính theo giờ kết thúc: trình duyệt làm chậm bộ đếm của tab ẩn.
            const endsAt = Date.now() + (value?.seconds ?? 0) * 1000;
            const tick = (): void => {
                left.value = Math.max(0, Math.ceil((endsAt - Date.now()) / 1000));
                if (left.value === 0) {
                    clearInterval(timer);
                }
            };
            timer = setInterval(tick, 1000);
            tick();
        },
        { immediate: true },
    );
    onBeforeUnmount(() => clearInterval(timer));

    return left;
}
