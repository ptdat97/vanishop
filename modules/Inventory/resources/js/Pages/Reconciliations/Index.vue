<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import Select from '@admin/Components/Select.vue';
import { filterChips } from '@admin/listFilters';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import { useListQuery, type ListSortState } from '@admin/list';
import type { ListPageProps } from '@admin/types';
import { Head } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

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
    filters: { source: string; open: boolean };
    sources: Record<string, string>;
    sort: ListSortState | null;
}>();

const list = useListQuery(() => props.baseUrl);
const filters = reactive({ ...props.filters });
const sourceOptions = computed(() => Object.entries(props.sources).map(([value, label]) => ({ value, label })));
const go = (page = 1, perPage = props.pagination.per_page, sort = props.sort): void =>
    list.visit({ source: filters.source, open: filters.open ? 1 : undefined, ...list.sortQuery(sort), page, per_page: perPage });
const chips = computed(() =>
    filterChips([
        { key: 'source', label: t('inventory::admin.reconciliations_index.source'), value: props.filters.source, options: props.sources },
        { key: 'open', label: t('inventory::admin.reconciliations_index.open'), value: props.filters.open ? t('inventory::admin.reconciliations_index.only_open') : '' },
    ]),
);
function removeFilter(key: string): void {
    Object.assign(filters, key === 'open' ? { open: false } : { source: '' });
    go();
}

const columns = [
    { key: 'source_label', label: t('inventory::admin.reconciliations_index.source') },
    { key: 'started_at', label: t('inventory::admin.reconciliations_index.started'), class: 'text-slate-500', sortable: true },
    { key: 'checked', label: t('inventory::admin.reconciliations_index.checked'), align: 'right' as const, sortable: true },
    { key: 'discrepancies', label: t('inventory::admin.reconciliations_index.differences'), align: 'right' as const, sortable: true },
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

    <ListFilterBar :list="list" :chips="chips" @submit="go()" @remove="removeFilter">
        <div class="w-full sm:w-64"><Select v-model="filters.source" :options="sourceOptions" :empty-label="t('inventory::admin.reconciliations_index.all_sources')" :aria-label="t('inventory::admin.reconciliations_index.source')" @change="go()" /></div>
        <label class="flex items-center gap-2 text-sm"><input v-model="filters.open" type="checkbox" data-filter-open @change="go()" /> {{ t('inventory::admin.reconciliations_index.only_open') }}</label>
    </ListFilterBar>
    <DataTable :columns="columns" :rows="runs" :list="list" :sort="sort" @sort="(next) => go(1, pagination.per_page, next)" :row-label="(run) => run.source_label" :row-url="(run) => `${baseUrl}/${run.id}`" :empty-text="t('inventory::admin.reconciliations_index.no_reconciliation_sessions_yet')">
        <template #cell-open="{ row }"><span :class="row.open > 0 ? 'font-medium text-red-600' : 'text-green-600'">{{ row.open }}</span></template>
    </DataTable>
    <Pagination :page="pagination" @change="go" @per-page-change="(size) => go(1, size)" />
</template>
