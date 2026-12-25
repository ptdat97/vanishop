<script setup lang="ts">
import { t } from '@admin/i18n';
import ImportPreview, { type ImportPreviewData } from '@admin/Components/ImportPreview.vue';
import { Link } from '@inertiajs/vue3';

type Line = { line: number; number: string; order_url: string | null; recipient: string | null; tracking: string; carrier: string | null; status: string };

/** Xem trước nhập mã vận đơn: mỗi dòng ghép với đơn và vận đơn đang chờ mã. */
defineProps<{
    preview: ImportPreviewData<Line>;
    statusLabels: Record<string, string>;
    urls: { back: string; apply: string | null };
}>();

const columns = [
    { key: 'number', label: t('fulfillment::admin.shipments_import.order') },
    { key: 'recipient', label: t('fulfillment::admin.shipments_import.recipient') },
    { key: 'tracking', label: t('fulfillment::admin.shipments_import.tracking'), class: 'font-mono' },
    { key: 'carrier', label: t('fulfillment::admin.shipments_import.carrier') },
];
</script>

<template>
    <ImportPreview :title="t('fulfillment::admin.shipments_import.title')" :subtitle="t('fulfillment::admin.shipments_import.subtitle')"
        :apply-label="t('fulfillment::admin.shipments_import.apply', { count: preview.summary.change ?? 0 })" :preview="preview" :columns="columns"
        :status-labels="statusLabels" :writes="['change']" :row-label="(line) => line.number || line.tracking" :urls="urls">
        <template #cell-number="{ row }">
            <Link v-if="row.order_url" :href="row.order_url" class="font-mono text-indigo-600 hover:underline">{{ row.number }}</Link>
            <span v-else class="font-mono">{{ row.number || '—' }}</span>
        </template>
        <template #cell-recipient="{ row }">{{ row.recipient ?? '—' }}</template>
        <template #cell-carrier="{ row }">{{ row.carrier ?? '—' }}</template>
    </ImportPreview>
</template>
