<script setup lang="ts" generic="Row extends object, SelectionKey extends string | number = number">
import ArrowIcon from '@admin/Components/ArrowIcon.vue';
import { panelClass } from '@admin/styles';
import { t } from '@admin/i18n';
import { nextSort, type ListQuery, type ListSortState } from '@admin/list';
import type { ExtensionList } from '@admin/types';
import { useTableSettings } from '@admin/useTableSettings';
import { router, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import TableSettingsMenu from './TableSettingsMenu.vue';

export interface DataTableColumn {
    key: string;
    label: string;
    align?: 'left' | 'right';
    /** Class thêm cho ô của cột (độ rộng, font mono…). */
    class?: string;
    /** Bấm tiêu đề để sắp xếp (server phải nhận khoá này — `ListSort` ở PHP). */
    sortable?: boolean;
    /** Ẩn mặc định (nhân viên bật lại trong "Cài đặt bảng"). */
    hidden?: boolean;
    /** `false`: luôn hiện, không có trong "Cài đặt bảng". Cột đầu và cột `actions` luôn hiện. */
    hideable?: boolean;
}

/**
 * Bảng danh sách Admin. Lọc, sắp xếp, phân trang ở server. Nội dung ô: slot `cell-<key>` (mặc định in `row[key]`).
 * `extensions` thêm cột của plugin và ô chọn dòng khi có thao tác hàng loạt (ADR-030 §4.A); `selectable` bật ô chọn cho
 * thao tác hàng loạt (slot `bulk`: thanh dính đáy dưới bảng, chỉ hiện khi đã chọn, nhận `selected` và `clear`; nút plugin
 * `ExtensionActions` cũng đặt trong slot này). Lựa chọn chỉ giữ các dòng
 * đang hiển thị (đổi trang/lọc → bỏ dòng không còn thấy). Khoá dòng mặc định là `row.id`; bảng không có id truyền `rowKey`.
 * Sắp xếp: cột `sortable` + `:sort` (trạng thái hiện tại) + `@sort` (trạng thái mới; `null` = thứ tự mặc định) —
 * thường qua `useListQuery` (@admin/list). `loading` làm mờ bảng khi đang tải. Trạng thái trống: slot `empty` (mặc định
 * `emptyText`). `list` (kết quả `useListQuery`): làm mờ khi đang tải và, khi đang lọc mà không có dòng, hiện "không có kết quả
 * khớp bộ lọc" kèm nút Xoá bộ lọc thay cho `emptyText`.
 * Cài đặt bảng (ADR-039, 2026-12-17): nút ở cuối dòng tiêu đề cho nhân viên ẩn/hiện cột (cột `hidden` ẩn mặc định, cột
 * `hideable: false` luôn hiện) và chọn mật độ dòng; lưu theo nhân viên trên trình duyệt. Bật tự động cho bảng danh sách có
 * `list` (khoá = tên trang Inertia); bảng khác truyền `tableId`, `:table-id="false"` để tắt. Cột đầu (và ô chọn) cố định
 * khi cuộn ngang.
 * Điện thoại (< 640px, L104): mỗi dòng thành một thẻ — cột đầu là tiêu đề thẻ, các cột sau xếp hai cột (nhãn trên giá trị), cột không
 * nhãn (thao tác) thành hàng nút cuối thẻ, ô trống tự ẩn; tiêu đề bảng chỉ còn ô chọn tất cả, nút sắp xếp và cài đặt bảng.
 * Chỉ bằng CSS (`.vani-table` trong admin.css), trang không phải khai báo gì. Cột ô chọn tự vẽ của trang đặt khoá `select`.
 * Mở dòng: dòng có một trang đích chính → `rowUrl` (cả dòng bấm được; Ctrl/⌘/Shift + bấm hoặc nút giữa chuột mở tab mới;
 * `null` = dòng không bấm được). Thao tác tại chỗ không đổi trang (mở hộp sửa, chọn dòng) → `rowClick`. Liên kết tới trang
 * khác trang đích chính, hoặc dòng không có trang đích rõ ràng → thẻ `Link`/`a` trong ô; bấm vào đó không kích hoạt dòng.
 */
const props = withDefaults(
    defineProps<{
        columns: DataTableColumn[];
        rows: Row[];
        extensions?: Pick<ExtensionList, 'columns' | 'values' | 'actions' | 'editValues' | 'urls'>;
        emptyText?: string;
        rowKey?: (row: Row, index: number) => string | number;
        rowLabel?: (row: Row) => string;
        rowClass?: (row: Row) => string | undefined;
        /** Trang đích chính của dòng; ưu tiên hơn `rowClick`. */
        rowUrl?: (row: Row) => string | null | undefined;
        /** Thao tác tại chỗ khi bấm dòng (không dùng để chuyển trang). */
        rowClick?: (row: Row) => void;
        /** Id số của dòng cho cột/thao tác của plugin (mặc định `row.id`). */
        extensionId?: (row: Row) => number;
        /** Khoá riêng cho lựa chọn của trang khi id không phải kiểu số. */
        selectionKey?: (row: Row) => SelectionKey;
        /** Dòng đang mở chi tiết (slot `expanded`, chiếm cả chiều ngang bảng). */
        expanded?: (row: Row) => boolean;
        /** Không viền/nền ngoài — khi bảng nằm trong khung đã có viền. */
        bare?: boolean;
        /** Ô chọn dòng cho thao tác hàng loạt của trang (không cần thao tác của plugin). */
        selectable?: boolean;
        sort?: ListSortState | null;
        loading?: boolean;
        list?: Pick<ListQuery, 'loading' | 'filtered' | 'clear'>;
        /** Khoá lưu cài đặt cột; mặc định tên trang Inertia khi có `list`, `false` = không có cài đặt bảng. */
        tableId?: string | false;
    }>(),
    {
        extensions: undefined,
        emptyText: () => t('shared::admin.data_table.no_data'),
        rowKey: (row: Row, index: number) => ((row as { id?: number | string }).id ?? index),
        rowLabel: (row: Row) => `#${String((row as { id?: number | string }).id ?? '')}`,
        rowClass: undefined,
        rowUrl: undefined,
        rowClick: undefined,
        extensionId: (row: Row) => Number((row as { id?: number }).id),
        expanded: undefined,
        selectable: false,
        sort: null,
        loading: false,
        list: undefined,
        tableId: undefined,
    },
);
const selected = defineModel<SelectionKey[]>('selected', { default: () => [] });
const emit = defineEmits<{ sort: [sort: ListSortState | null] }>();

const busy = computed(() => props.loading || (props.list?.loading.value ?? false));
const filteredEmpty = computed(() => props.rows.length === 0 && (props.list?.filtered.value ?? false));
const page = usePage();
const settingsId = computed(() => (props.tableId === false ? null : (props.tableId ?? (props.list ? page.component : null))));
const allExtensionColumns = computed(() => props.extensions?.columns ?? []);
/** Cột của trang + cột plugin (khoá `ext:<key>`) theo thứ tự hiển thị — để chọn ẩn/hiện. */
const settingsColumns = computed(() => [...props.columns, ...allExtensionColumns.value.map((column) => ({ key: `ext:${column.key}`, label: column.label }))]);
const settings = useTableSettings(() => settingsId.value, () => settingsColumns.value);
const visibleColumns = computed(() => props.columns.filter((column) => !settings.hidden.value.includes(column.key)));
const extensionColumns = computed(() => allExtensionColumns.value.filter((column) => !settings.hidden.value.includes(`ext:${column.key}`)));
const pad = computed(() => (settings.density.value === 'compact' ? 'py-1' : 'py-2'));
const canSelect = computed(() => props.selectable || (props.extensions?.actions.length ?? 0) > 0);
const span = computed(() => visibleColumns.value.length + extensionColumns.value.length + (canSelect.value ? 1 : 0) + (settingsId.value ? 1 : 0));
const idOf = (row: Row): SelectionKey => props.selectionKey?.(row) ?? (props.extensionId(row) as SelectionKey);
const allSelected = computed(() => props.rows.length > 0 && props.rows.every((row) => selected.value.includes(idOf(row))));

// Đổi trang/lọc: bỏ khỏi lựa chọn các dòng không còn hiển thị (thao tác hàng loạt không chạm dòng người dùng không thấy).
watch(
    () => props.rows,
    (rows) => {
        const visible = new Set(rows.map(idOf));
        if (selected.value.some((id) => !visible.has(id))) {
            selected.value = selected.value.filter((id) => visible.has(id));
        }
    },
);

function clearSelection(): void {
    selected.value = [];
}

function ariaSort(column: DataTableColumn): 'ascending' | 'descending' | 'none' | undefined {
    if (!column.sortable) return undefined;
    if (props.sort?.key !== column.key) return 'none';
    return props.sort.direction === 'asc' ? 'ascending' : 'descending';
}

function toggleAll(): void {
    selected.value = allSelected.value ? [] : props.rows.map(idOf);
}

function cell(row: Row, key: string): unknown {
    return (row as Record<string, unknown>)[key];
}

function isSelected(row: Row): boolean {
    return canSelect.value && selected.value.includes(idOf(row));
}

/** Cột đầu cố định khi cuộn ngang. Ô cố định lấy nền của dòng (`bg-inherit`) để chữ cuộn bên dưới không lộ ra. */
function stickyColumnClass(index: number, header = false): string[] {
    return index === 0 ? ['sticky', canSelect.value ? 'left-8' : 'left-0', 'z-10', header ? 'bg-slate-50' : 'bg-inherit'] : [];
}

/** Cột ô chọn: của bảng, hoặc của trang (khoá `select`). */
const isSelectColumn = (column: DataTableColumn): boolean => column.key === 'select';
const cardColumns = computed(() => visibleColumns.value.filter((column) => !isSelectColumn(column)));
/** Thẻ điện thoại: cột đầu không nhãn là ảnh, đứng cạnh tiêu đề; tiêu đề là cột đầu tiên còn lại. */
const mediaKey = computed(() => (cardColumns.value[0]?.label === '' && cardColumns.value.length > 1 ? cardColumns.value[0].key : undefined));
const titleKey = computed(() => cardColumns.value.find((column) => column.key !== mediaKey.value)?.key);

/** Vai trò của ô trong thẻ điện thoại (`data-cell`): ô chọn, ảnh, tiêu đề, hàng nút, hoặc cặp nhãn–giá trị. */
function cellRole(column: DataTableColumn): 'select' | 'media' | 'title' | 'actions' | 'field' {
    if (isSelectColumn(column)) return 'select';
    if (column.key === mediaKey.value) return 'media';
    if (column.key === titleKey.value) return 'title';

    return column.label === '' ? 'actions' : 'field';
}

/** Tiêu đề bảng còn việc để làm trên điện thoại (chọn tất cả, sắp xếp, cài đặt); không thì ẩn cả hàng. */
const headUseful = computed(() => canSelect.value || settingsId.value !== null || visibleColumns.value.some((column) => column.sortable || isSelectColumn(column)));

/** Nền của dòng (ô cố định thừa hưởng): dòng chọn, `rowClass` có nền riêng, hoặc trắng. */
function rowBackground(row: Row): string {
    if (isSelected(row)) return 'bg-indigo-50 hover:bg-indigo-50';

    return /(^|\s)bg-/.test(props.rowClass?.(row) ?? '') ? 'hover:bg-slate-50' : 'bg-white hover:bg-slate-50';
}

function isClickable(row: Row): boolean {
    return Boolean(props.rowUrl?.(row)) || props.rowClick !== undefined;
}

/** Bấm vào liên kết, nút hay ô nhập trong ô: phần tử đó tự xử lý, không mở dòng. */
function onControl(event: MouseEvent): boolean {
    return event.target instanceof Element && event.target.closest('a, button, input, select, textarea, form, label, [role="button"], [role="link"], [contenteditable="true"]') !== null;
}

function openRow(row: Row, newTab: boolean): void {
    const url = props.rowUrl?.(row);
    if (!url) {
        props.rowClick?.(row);
    } else if (newTab) {
        window.open(url, '_blank', 'noopener');
    } else {
        router.visit(url);
    }
}

function handleRowClick(event: MouseEvent, row: Row): void {
    // Vừa bôi đen chữ trong dòng (để sao chép) thì không mở dòng.
    if (!isClickable(row) || onControl(event) || window.getSelection()?.type === 'Range') {
        return;
    }

    openRow(row, event.ctrlKey || event.metaKey || event.shiftKey);
}

/** Nút giữa chuột: mở trang của dòng ở tab mới như một liên kết. */
function handleRowAuxClick(event: MouseEvent, row: Row): void {
    if (event.button === 1 && props.rowUrl?.(row) && !onControl(event)) {
        openRow(row, true);
    }
}

/** Chặn chế độ cuộn tự động của nút giữa và việc bôi đen chữ khi Shift + bấm. */
function handleRowMouseDown(event: MouseEvent, row: Row): void {
    if ((event.button === 1 || event.shiftKey) && props.rowUrl?.(row) && !onControl(event)) {
        event.preventDefault();
    }
}
</script>

<template>
    <div>
    <div
        class="overflow-x-auto transition-opacity"
        role="region"
        :aria-label="t('shared::admin.data_table.data_table_scroll_horizontally_see')"
        tabindex="0"
        :aria-busy="busy || undefined"
        :class="[bare ? '' : panelClass, busy ? 'pointer-events-none opacity-60' : '']"
    >
        <table class="vani-table w-full text-sm">
            <thead :data-phone-head="headUseful" class="border-b border-slate-200 bg-slate-50 text-left text-[11px] tracking-[0.08em] text-slate-500 uppercase">
                <tr>
                    <th v-if="canSelect" data-cell="select" class="sticky left-0 z-20 w-8 bg-slate-50 px-2" :class="pad">
                        <label><input type="checkbox" :checked="allSelected" :aria-label="t('shared::admin.data_table.select_all_current_page')" @change="toggleAll" /></label>
                    </th>
                    <th v-for="(column, index) in visibleColumns" :key="column.key" scope="col" class="px-4 font-medium" :class="[pad, column.align === 'right' ? 'text-right' : '', column.class, ...stickyColumnClass(index, true)]" :data-cell="isSelectColumn(column) ? 'select' : column.sortable ? 'sort' : undefined" :aria-sort="ariaSort(column)">
                        <button
                            v-if="column.sortable"
                            type="button"
                            class="inline-flex items-center gap-1 rounded tracking-[inherit] uppercase hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                            :class="sort?.key === column.key ? 'text-slate-900' : ''"
                            :title="t('shared::admin.data_table.sort_label', { label: column.label })"
                            @click="emit('sort', nextSort(sort, column.key))"
                        >
                            <slot :name="`head-${column.key}`" :column="column">{{ column.label }}</slot>
                            <ArrowIcon :name="sort?.key === column.key ? (sort.direction === 'asc' ? 'chevron-up' : 'chevron-down') : 'chevrons-up-down'" class="size-3 shrink-0" />
                        </button>
                        <slot v-else :name="`head-${column.key}`" :column="column">{{ column.label }}</slot>
                    </th>
                    <th v-for="column in extensionColumns" :key="`ext-${column.key}`" scope="col" class="px-4 font-medium" :class="pad">{{ column.label }}</th>
                    <th v-if="settingsId" data-cell="settings" class="w-8 px-1 py-0.5 text-right">
                        <TableSettingsMenu
                            :columns="settingsColumns.filter((column) => settings.hideable.value.some((hideable) => hideable.key === column.key))"
                            :hidden="settings.hidden.value"
                            :density="settings.density.value"
                            @toggle="settings.setVisible"
                            @density="settings.setDensity"
                            @reset="settings.resetColumns"
                        />
                    </th>
                </tr>
            </thead>
            <tbody>
                <template v-for="(row, index) in rows" :key="rowKey(row, index)">
                <tr
                    class="border-t border-slate-100 transition-colors"
                    :class="[rowClass?.(row), rowBackground(row), isClickable(row) ? 'cursor-pointer focus-visible:outline-2 focus-visible:outline-indigo-600 focus-visible:bg-indigo-50' : '']"
                    :tabindex="isClickable(row) ? 0 : undefined"
                    :aria-label="isClickable(row) ? t('shared::admin.data_table.open_row_label', { row_label: rowLabel(row) }) : undefined"
                    :data-row-url="rowUrl?.(row) ?? undefined"
                    :aria-selected="canSelect ? isSelected(row) : undefined"
                    @click="handleRowClick($event, row)"
                    @auxclick="handleRowAuxClick($event, row)"
                    @mousedown="handleRowMouseDown($event, row)"
                    @keydown.enter.self="openRow(row, $event.ctrlKey || $event.metaKey)"
                    @keydown.space.self.prevent="openRow(row, false)"
                >
                    <td v-if="canSelect" data-cell="select" class="sticky left-0 z-10 bg-inherit px-2" :class="pad">
                        <label><input v-model="selected" class="focus-visible:outline-2 focus-visible:outline-indigo-600" type="checkbox" :value="idOf(row)" :aria-label="t('shared::admin.data_table.select_row_label', { row_label: rowLabel(row) })" /></label>
                    </td>
                    <td v-for="(column, columnIndex) in visibleColumns" :key="column.key" class="px-4" :class="[pad, column.align === 'right' ? 'text-right' : '', column.class, ...stickyColumnClass(columnIndex)]" :data-cell="cellRole(column)" :data-label="column.label || undefined">
                        <slot :name="`cell-${column.key}`" :row="row" :index="index">{{ cell(row, column.key) }}</slot>
                    </td>
                    <td v-for="column in extensionColumns" :key="`ext-${column.key}`" class="px-4 whitespace-pre-line" :class="pad" data-cell="field" :data-label="column.label">
                        <slot
                            :name="`cell-${column.key}`"
                            :row="row"
                            :index="index"
                            :value="extensions?.values[extensionId(row)]?.[column.key] ?? '—'"
                            :edit-value="extensions?.editValues?.[extensionId(row)]?.[column.key] ?? null"
                            :url="extensions?.urls?.[extensionId(row)]?.[column.key]"
                        >
                            {{ extensions?.values[extensionId(row)]?.[column.key] ?? '—' }}
                        </slot>
                    </td>
                    <td v-if="settingsId" />
                </tr>
                <tr v-if="expanded?.(row)" class="border-t border-slate-100 bg-slate-50">
                    <td :colspan="span" class="px-4 py-2"><slot name="expanded" :row="row" /></td>
                </tr>
                </template>
                <tr v-if="!rows.length">
                    <td :colspan="span" class="px-4 py-6 text-center text-slate-500">
                        <p v-if="filteredEmpty" data-filtered-empty>
                            {{ t('shared::admin.data_table.no_filtered_results') }}
                            <button type="button" class="ml-1 font-medium text-slate-900 underline underline-offset-2 hover:text-slate-700" data-clear-filters @click="list?.clear()">{{ t('shared::admin.data_table.clear_filters') }}</button>
                        </p>
                        <slot v-else name="empty">{{ emptyText }}</slot>
                    </td>
                </tr>
            </tbody>
            <tfoot v-if="$slots.footer" class="border-t border-slate-200 bg-slate-50">
                <slot name="footer" :span="span" />
            </tfoot>
        </table>
    </div>
    <p v-if="$slots.bulk" class="sr-only" aria-live="polite">{{ selected.length ? t('shared::admin.data_table.count_selected', { count: selected.length }) : '' }}</p>
    <!-- Thao tác hàng loạt: chỉ khi đã chọn; dính đáy màn hình như thanh Lưu, không xô bảng khi tick chọn (L111). -->
    <div v-if="$slots.bulk && selected.length" class="sticky bottom-0 z-20 mt-3 flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 bg-white/95 px-4 py-3 text-sm shadow-lg backdrop-blur" data-bulk-bar>
        <span class="font-medium">{{ t('shared::admin.data_table.count_selected', { count: selected.length }) }}</span>
        <button type="button" class="text-slate-500 underline-offset-2 hover:text-slate-900 hover:underline" data-bulk-clear @click="clearSelection">{{ t('shared::admin.data_table.deselect') }}</button>
        <slot name="bulk" :selected="selected" :clear="clearSelection" />
    </div>
    </div>
</template>
