<script setup lang="ts">
import { t } from '@admin/i18n';
import ImportPreview, { type ImportPreviewData } from '@admin/Components/ImportPreview.vue';

type Line = { line: number; sku: string; location: string; current: number | null; new: number | null; status: string };

/** Xem trước nhập tồn từ file: chỉ dòng "Thay đổi" được ghi (như kiểm kê). */
defineProps<{
    preview: ImportPreviewData<Line>;
    statusLabels: Record<string, string>;
    urls: { back: string; apply: string | null };
}>();

const columns = [
    { key: 'sku', label: 'SKU', class: 'font-mono' },
    { key: 'location', label: t('inventory::admin.stock_import.warehouse') },
    { key: 'current', label: t('inventory::admin.stock_import.current'), align: 'right' as const },
    { key: 'new', label: t('inventory::admin.stock_import.new'), align: 'right' as const },
];
</script>

<template>
    <ImportPreview :title="t('inventory::admin.stock_import.stock_import_preview')" :subtitle="t('inventory::admin.stock_import.nothing_written_yet_check_then')"
        :apply-label="t('inventory::admin.stock_import.apply_change_changes', { change: preview.summary.change ?? 0 })" :preview="preview" :columns="columns"
        :status-labels="statusLabels" :writes="['change']" :row-label="(line) => line.sku" :urls="urls"
        :hidden-note="t('inventory::admin.stock_import.large_file_showing_count_lines', { count: preview.lines.length, hidden_lines: preview.hidden_lines })">
        <template #cell-location="{ row }">{{ row.location || '—' }}</template>
        <template #cell-current="{ row }">{{ row.current ?? '—' }}</template>
        <template #cell-new="{ row }"><span class="font-medium">{{ row.new ?? '—' }}</span></template>
    </ImportPreview>
</template>
