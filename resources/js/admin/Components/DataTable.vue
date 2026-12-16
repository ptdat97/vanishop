<script setup lang="ts" generic="Row extends object, SelectionKey extends string | number = number">
import { panelClass } from '@admin/styles';
import { t } from '@admin/i18n';
import { nextSort, type ListQuery, type ListSortState } from '@admin/list';
import type { ExtensionList } from '@admin/types';
import { router } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

export interface DataTableColumn {
    key: string;
    label: string;
    align?: 'left' | 'right';
    /** Class thêm cho ô của cột (độ rộng, font mono…). */
    class?: string;
    /** Bấm tiêu đề để sắp xếp (server phải nhận khoá này — `ListSort` ở PHP). */
    sortable?: boolean;
}

/**
 * Bảng danh sách Admin. Lọc, sắp xếp, phân trang ở server. Nội dung ô: slot `cell-<key>` (mặc định in `row[key]`).
 * `extensions` thêm cột của plugin và ô chọn dòng khi có thao tác hàng loạt (ADR-030 §4.A); `selectable` bật ô chọn cho
 * thao tác hàng loạt của chính trang (slot `bulk` hiện khi đã chọn, nhận `selected` và `clear`). Lựa chọn chỉ giữ các dòng
 * đang hiển thị (đổi trang/lọc → bỏ dòng không còn thấy). Khoá dòng mặc định là `row.id`; bảng không có id truyền `rowKey`.
 * Sắp xếp: cột `sortable` + `:sort` (trạng thái hiện tại) + `@sort` (trạng thái mới; `null` = thứ tự mặc định) —
 * thường qua `useListQuery` (@admin/list). `loading` làm mờ bảng khi đang tải. Trạng thái trống: slot `empty` (mặc định
 * `emptyText`). `list` (kết quả `useListQuery`): làm mờ khi đang tải và, khi đang lọc mà không có dòng, hiện "không có kết quả
 * khớp bộ lọc" kèm nút Xoá bộ lọc thay cho `emptyText`.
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
    },
);
const selected = defineModel<SelectionKey[]>('selected', { default: () => [] });
const emit = defineEmits<{ sort: [sort: ListSortState | null] }>();

const busy = computed(() => props.loading || (props.list?.loading.value ?? false));
const filteredEmpty = computed(() => props.rows.length === 0 && (props.list?.filtered.value ?? false));
const extensionColumns = computed(() => props.extensions?.columns ?? []);
const canSelect = computed(() => props.selectable || (props.extensions?.actions.length ?? 0) > 0);
const span = computed(() => props.columns.length + extensionColumns.value.length + (canSelect.value ? 1 : 0));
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

function mobileColumnClass(column: DataTableColumn, index: number, row?: Row): string[] {
    const classes: string[] = [];
    if (index === 0) {
        classes.push('max-sm:sticky', canSelect.value ? 'max-sm:left-8' : 'max-sm:left-0', 'max-sm:z-10');
    } else if (column.key === 'actions') {
        classes.push('max-sm:sticky', 'max-sm:right-0', 'max-sm:z-10');
    } else {
        return classes;
    }

    classes.push(row && isSelected(row) ? 'max-sm:bg-indigo-50' : 'max-sm:bg-white');
    return classes;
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
    <div v-if="$slots.bulk && selected.length" class="mb-2 flex flex-wrap items-center gap-2 rounded-md border border-slate-900 bg-slate-900 px-3 py-2 text-sm text-white" data-bulk-bar>
        <span class="font-medium text-white">{{ t('shared::admin.data_table.count_selected', { count: selected.length }) }}</span>
        <button type="button" class="text-indigo-200 underline-offset-2 hover:underline" @click="clearSelection">{{ t('shared::admin.data_table.deselect') }}</button>
        <slot name="bulk" :selected="selected" :clear="clearSelection" />
    </div>
    <div
        class="overflow-x-auto transition-opacity"
        role="region"
        :aria-label="t('shared::admin.data_table.data_table_scroll_horizontally_see')"
        tabindex="0"
        :aria-busy="busy || undefined"
        :class="[bare ? '' : panelClass, busy ? 'pointer-events-none opacity-60' : '']"
    >
        <table class="w-full max-sm:min-w-max text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-left text-[11px] tracking-[0.08em] text-slate-500 uppercase">
                <tr>
                    <th v-if="canSelect" class="w-8 px-2 py-2 max-sm:sticky max-sm:left-0 max-sm:z-20 bg-slate-50">
                        <input type="checkbox" :checked="allSelected" :aria-label="t('shared::admin.data_table.select_all_current_page')" @change="toggleAll" />
                    </th>
                    <th v-for="(column, index) in columns" :key="column.key" scope="col" class="px-4 py-2 font-medium max-sm:bg-slate-50" :class="[column.align === 'right' ? 'text-right' : '', column.class, ...mobileColumnClass(column, index)]" :aria-sort="ariaSort(column)">
                        <button
                            v-if="column.sortable"
                            type="button"
                            class="inline-flex items-center gap-1 rounded tracking-[inherit] uppercase hover:text-slate-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                            :class="sort?.key === column.key ? 'text-slate-900' : ''"
                            :title="t('shared::admin.data_table.sort_label', { label: column.label })"
                            @click="emit('sort', nextSort(sort, column.key))"
                        >
                            <slot :name="`head-${column.key}`" :column="column">{{ column.label }}</slot>
                            <span aria-hidden="true" class="text-xs">{{ sort?.key === column.key ? (sort.direction === 'asc' ? '▲' : '▼') : '↕' }}</span>
                        </button>
                        <slot v-else :name="`head-${column.key}`" :column="column">{{ column.label }}</slot>
                    </th>
                    <th v-for="column in extensionColumns" :key="`ext-${column.key}`" scope="col" class="px-4 py-2 font-medium">{{ column.label }}</th>
                </tr>
            </thead>
            <tbody>
                <template v-for="(row, index) in rows" :key="rowKey(row, index)">
                <tr
                    class="border-t border-slate-100 transition-colors hover:bg-slate-50"
                    :class="[rowClass?.(row), isSelected(row) ? 'bg-indigo-50 hover:bg-indigo-50' : '', isClickable(row) ? 'cursor-pointer focus-visible:outline-2 focus-visible:outline-indigo-600 focus-visible:bg-indigo-50' : '']"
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
                    <td v-if="canSelect" class="px-2 py-2 max-sm:sticky max-sm:left-0 max-sm:z-10" :class="isSelected(row) ? 'max-sm:bg-indigo-50' : 'max-sm:bg-white'">
                        <input v-model="selected" class="focus-visible:outline-2 focus-visible:outline-indigo-600" type="checkbox" :value="idOf(row)" :aria-label="t('shared::admin.data_table.select_row_label', { row_label: rowLabel(row) })" />
                    </td>
                    <td v-for="(column, columnIndex) in columns" :key="column.key" class="px-4 py-2" :class="[column.align === 'right' ? 'text-right' : '', column.class, ...mobileColumnClass(column, columnIndex, row)]">
                        <slot :name="`cell-${column.key}`" :row="row" :index="index">{{ cell(row, column.key) }}</slot>
                    </td>
                    <td v-for="column in extensionColumns" :key="`ext-${column.key}`" class="px-4 py-2 whitespace-pre-line">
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
    </div>
</template>
