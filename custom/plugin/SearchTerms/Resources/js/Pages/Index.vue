<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import { useListQuery } from '@admin/list';
import { filterChips } from '@admin/listFilters';
import { inputClass, secondaryButton } from '@admin/styles';
import type { ListPageProps } from '@admin/types';
import { Head } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

const props = defineProps<{
    baseUrl: string;
    filters: { days: number; without_results: boolean; q: string };
    periods: number[];
    terms: Array<{ term: string; searches: number; results: number; last_searched: string }>;
    pagination: ListPageProps;
}>();

const list = useListQuery(() => props.baseUrl);
const filters = reactive({ q: props.filters.q, days: String(props.filters.days), without_results: props.filters.without_results ? '1' : '' });

const columns = [
    { key: 'term', label: t('vani-search-terms::admin.index.term') },
    { key: 'searches', label: t('vani-search-terms::admin.index.searches'), align: 'right' as const, class: 'tabular-nums' },
    { key: 'results', label: t('vani-search-terms::admin.index.results'), align: 'right' as const, class: 'tabular-nums' },
    { key: 'last_searched', label: t('vani-search-terms::admin.index.last_searched'), class: 'whitespace-nowrap tabular-nums' },
];
const periodOptions = props.periods.map((days) => ({ value: String(days), label: t('vani-search-terms::admin.index.period_days', { days }) }));
const resultOptions = [{ value: '1', label: t('vani-search-terms::admin.index.without_results') }];
const chips = computed(() => filterChips([
    { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.filters.q },
    { key: 'without_results', label: t('vani-search-terms::admin.index.which'), value: props.filters.without_results ? '1' : '', options: resultOptions },
]));

function search(page = 1, perPage = props.pagination.per_page): void {
    list.visit({ ...filters, page, per_page: perPage });
}

function removeFilter(key: string): void {
    Object.assign(filters, { [key]: '' });
    search();
}
</script>

<template>
    <div>
        <Head :title="t('vani-search-terms::admin.index.title')" />
        <PageHeader :title="t('vani-search-terms::admin.index.title')" :subtitle="t('vani-search-terms::admin.index.subtitle')" />

        <ListFilterBar :list="list" :chips="chips" @submit="search()" @remove="removeFilter">
            <input v-model="filters.q" :class="inputClass" class="sm:w-64" type="search" :placeholder="t('vani-search-terms::admin.index.find')" :aria-label="t('vani-search-terms::admin.index.find')" />
            <div class="w-48"><Select v-model="filters.days" :options="periodOptions" :aria-label="t('vani-search-terms::admin.index.period')" /></div>
            <div class="w-52"><Select v-model="filters.without_results" :options="resultOptions" :empty-label="t('vani-search-terms::admin.index.all')" :aria-label="t('vani-search-terms::admin.index.which')" /></div>
            <button type="submit" :class="secondaryButton">{{ t('vani-search-terms::admin.index.filter') }}</button>
        </ListFilterBar>

        <DataTable :columns="columns" :rows="terms" :row-key="(row) => row.term" :list="list" :empty-text="t('vani-search-terms::admin.index.empty')">
            <template #cell-results="{ row }">
                <span v-if="row.results === 0" class="font-medium text-red-700">{{ t('vani-search-terms::admin.index.no_results') }}</span>
                <template v-else>{{ row.results }}</template>
            </template>
        </DataTable>
        <Pagination :page="pagination" @change="search" @per-page-change="(size) => search(1, size)" />
    </div>
</template>
