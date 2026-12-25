<script lang="ts">
export type ImportLine = { line: number; status: string };
export type ImportPreviewData<Line extends ImportLine> = { file: string; lines: Line[]; hidden_lines: number; summary: Record<string, number> };
</script>

<script setup lang="ts" generic="Line extends ImportLine">
import DataTable, { type DataTableColumn } from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import { t } from '@admin/i18n';
import { primaryButton } from '@admin/styles';
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

/**
 * Trang xem trước khi nhập file theo dòng (tồn kho, giá, mã vận đơn): số đếm theo trạng thái, dòng lỗi tô đỏ, chưa ghi gì cho
 * tới khi bấm Áp dụng. Cột "Dòng" và "Kết quả" có sẵn; `columns` là các cột ở giữa, nội dung ô qua slot `cell-<key>`.
 */
const props = defineProps<{
    title: string;
    subtitle: string;
    applyLabel: string;
    preview: ImportPreviewData<Line>;
    columns: DataTableColumn[];
    statusLabels: Record<string, string>;
    /** Trạng thái sẽ được ghi khi áp dụng; trạng thái khác, trừ `same`, là lỗi. */
    writes: string[];
    rowLabel: (row: Line) => string;
    /** Ghi chú khi file dài hơn số dòng hiển thị (mặc định câu chung). */
    hiddenNote?: string;
    urls: { back: string; apply: string | null };
}>();
const slots = defineSlots<Record<`cell-${string}`, (props: { row: Line }) => unknown>>();

const allColumns = computed<DataTableColumn[]>(() => [
    { key: 'line', label: t('shared::admin.import_preview.line') },
    ...props.columns,
    { key: 'status', label: t('shared::admin.import_preview.result') },
]);
const problem = (status: string): boolean => status !== 'same' && !props.writes.includes(status);
const hideUnchanged = ref(true);
const shown = computed(() => (hideUnchanged.value ? props.preview.lines.filter((line) => line.status !== 'same') : props.preview.lines));
const applying = ref(false);

function apply(): void {
    if (!props.urls.apply || applying.value) return;
    applying.value = true;
    router.post(props.urls.apply, {}, { onFinish: () => (applying.value = false) });
}
</script>

<template>
    <div>
        <Head :title="title" />
        <PageHeader :back-url="urls.back" :title="t('shared::admin.import_preview.file', { file: preview.file })" :subtitle="subtitle">
            <button v-if="urls.apply" type="button" :class="primaryButton" :disabled="applying" data-apply @click="apply">{{ applyLabel }}</button>
        </PageHeader>

        <div class="mb-4 flex flex-wrap gap-2 text-sm" data-import-summary>
            <span v-for="(count, status) in preview.summary" :key="status" class="rounded-full px-3 py-1" :class="problem(String(status)) ? 'bg-red-50 text-red-700' : 'bg-slate-100'">
                {{ statusLabels[status] ?? status }}: {{ count }}
            </span>
        </div>
        <p v-if="!urls.apply" class="mb-4 text-sm text-slate-600">{{ t('shared::admin.import_preview.nothing_to_apply') }}</p>
        <label v-if="preview.summary.same" class="mb-2 flex items-center gap-2 text-sm"><input v-model="hideUnchanged" type="checkbox" /> {{ t('shared::admin.import_preview.hide_unchanged') }}</label>

        <DataTable :columns="allColumns" :rows="shown" :row-key="(row) => row.line" :row-label="rowLabel" :empty-text="t('shared::admin.import_preview.empty')">
            <template v-for="column in columns.filter((item) => slots[`cell-${item.key}`])" :key="column.key" #[`cell-${column.key}`]="{ row }">
                <slot :name="`cell-${column.key}`" :row="row" />
            </template>
            <template #cell-status="{ row }">
                <span :class="problem(row.status) ? 'text-red-600' : row.status === 'same' ? 'text-slate-500' : 'text-indigo-700'">{{ statusLabels[row.status] ?? row.status }}</span>
            </template>
        </DataTable>
        <p v-if="preview.hidden_lines > 0" class="mt-2 text-xs text-slate-500">
            {{ hiddenNote ?? t('shared::admin.import_preview.hidden_lines', { count: preview.lines.length, hidden: preview.hidden_lines }) }}
        </p>
    </div>
</template>
