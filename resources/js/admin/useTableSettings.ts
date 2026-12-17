import type { SharedProps } from '@admin/types';
import { usePage } from '@inertiajs/vue3';
import { type Ref, computed, ref, watch } from 'vue';
import { type HideableColumn, type TableDensity, browserStorage, canHide, columnsKey, densityKey, readDensity, readHidden, writeDensity, writeHidden } from './tableSettings';

/** Mật độ dòng dùng chung mọi bảng trên trang: đổi ở một bảng, các bảng khác đổi theo. */
let sharedDensity: Ref<TableDensity> | null = null;

/**
 * Cột đang ẩn của một bảng (`tableId` null = không cho chỉnh, hiện mọi cột) và mật độ dòng, theo nhân viên đang đăng nhập.
 */
export function useTableSettings(tableId: () => string | null, columns: () => HideableColumn[]) {
    const page = usePage<SharedProps>();
    const staffId = (): number | null => page.props.auth?.staff?.id ?? null;
    const storage = browserStorage();
    const key = computed(() => (tableId() ? columnsKey(staffId(), tableId() as string) : null));
    const hidden = ref<string[]>([]);

    watch(
        [key, () => columns().map((column) => column.key).join('|')],
        () => {
            hidden.value = key.value ? readHidden(storage, key.value, columns()) : [];
        },
        { immediate: true },
    );

    sharedDensity ??= ref(readDensity(storage, densityKey(staffId())));
    const density = sharedDensity;

    function setVisible(columnKey: string, visible: boolean): void {
        if (!key.value) return;
        const next = visible ? hidden.value.filter((hiddenKey) => hiddenKey !== columnKey) : [...new Set([...hidden.value, columnKey])];
        hidden.value = next;
        writeHidden(storage, key.value, next, columns());
    }

    function resetColumns(): void {
        if (!key.value) return;
        hidden.value = readHidden(null, key.value, columns());
        writeHidden(storage, key.value, hidden.value, columns());
    }

    function setDensity(value: TableDensity): void {
        density.value = value;
        writeDensity(storage, densityKey(staffId()), value);
    }

    const hideable = computed(() => columns().filter(canHide));

    return { hidden, density, hideable, setVisible, resetColumns, setDensity };
}
