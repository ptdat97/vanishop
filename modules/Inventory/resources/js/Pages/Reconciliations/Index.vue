<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import { useListQuery } from '@admin/list';
import type { ListPageProps } from '@admin/types';
import { Head } from '@inertiajs/vue3';

type ReconciliationRun = {
    id: number;
    source: string;
    source_label: string;
    checked: number;
    discrepancies: number;
    repaired: number;
    open: number;
    started_at: string | null;
    finished_at: string | null;
};

const props = defineProps<{
    baseUrl: string;
    runs: ReconciliationRun[];
    pagination: ListPageProps;
}>();

const list = useListQuery(() => props.baseUrl);
const go = (page = 1, perPage = props.pagination.per_page): void => list.visit({ page, per_page: perPage });

const columns = [
    { key: 'source_label', label: t('inventory::admin.reconciliations_index.source') },
    { key: 'started_at', label: t('inventory::admin.reconciliations_index.started'), class: 'text-slate-500' },
    { key: 'checked', label: t('inventory::admin.reconciliations_index.checked'), align: 'right' as const },
    { key: 'discrepancies', label: t('inventory::admin.reconciliations_index.differences'), align: 'right' as const },
    { key: 'repaired', label: t('inventory::admin.reconciliations_index.resolved'), align: 'right' as const },
    { key: 'open', label: t('inventory::admin.reconciliations_index.open'), align: 'right' as const },
];
</script>

<template>
    <Head :title="t('inventory::admin.reconciliations_index.stock_reconciliation')" />
    <PageHeader
        :title="t('inventory::admin.reconciliations_index.stock_reconciliation')"
        :subtitle="t('inventory::admin.reconciliations_index.results_vaniinventoryverify_daily_vaniwarehousereconcile_external')"
    />

    <DataTable :columns="columns" :rows="runs" :list="list" :row-label="(run) => run.source_label" :row-url="(run) => `${baseUrl}/${run.id}`" :empty-text="t('inventory::admin.reconciliations_index.no_reconciliation_sessions_yet')">
        <template #cell-open="{ row }"><span :class="row.open > 0 ? 'font-medium text-red-600' : 'text-green-600'">{{ row.open }}</span></template>
    </DataTable>
    <Pagination :page="pagination" @change="go" @per-page-change="(size) => go(1, size)" />
</template>
