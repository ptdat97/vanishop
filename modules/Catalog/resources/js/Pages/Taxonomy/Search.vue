<script setup lang="ts">
import { t } from '@admin/i18n';
import AdminButton from '@admin/Components/AdminButton.vue';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import DataTable from '@admin/Components/DataTable.vue';
import FormField from '@admin/Components/FormField.vue';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import { useListQuery } from '@admin/list';
import { filterChips } from '@admin/listFilters';
import { inputClass, secondaryButton } from '@admin/styles';
import type { ListPageProps } from '@admin/types';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

const props = defineProps<{
    baseUrl: string;
    synonymsUrl: string;
    synonyms: string;
    filters: { days: number; without_results: boolean; q: string };
    periods: number[];
    terms: Array<{ term: string; searches: number; results: number; last_searched: string }>;
    pagination: ListPageProps;
    canManage: boolean;
}>();

const form = useForm({ synonyms: props.synonyms });
const list = useListQuery(() => props.baseUrl);
const filters = reactive({ q: props.filters.q, days: String(props.filters.days), without_results: props.filters.without_results ? '1' : '' });

const columns = [
    { key: 'term', label: t('catalog::admin.taxonomy_search.term') },
    { key: 'searches', label: t('catalog::admin.taxonomy_search.searches'), align: 'right' as const, class: 'tabular-nums' },
    { key: 'results', label: t('catalog::admin.taxonomy_search.results'), align: 'right' as const, class: 'tabular-nums' },
    { key: 'last_searched', label: t('catalog::admin.taxonomy_search.last_searched'), class: 'whitespace-nowrap tabular-nums' },
];
const periodOptions = props.periods.map((days) => ({ value: String(days), label: t('catalog::admin.taxonomy_search.period_days', { days }) }));
const resultOptions = [{ value: '1', label: t('catalog::admin.taxonomy_search.without_results') }];
const chips = computed(() => filterChips([
    { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.filters.q },
    { key: 'without_results', label: t('catalog::admin.taxonomy_search.which'), value: props.filters.without_results ? '1' : '', options: resultOptions },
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
        <Head :title="t('catalog::admin.taxonomy_search.title')" />
        <PageHeader :title="t('catalog::admin.taxonomy_search.title')" :subtitle="t('catalog::admin.taxonomy_search.subtitle')" />

        <ListFilterBar :list="list" :chips="chips" @submit="search()" @remove="removeFilter">
            <input v-model="filters.q" :class="inputClass" class="sm:w-64" type="search" :placeholder="t('catalog::admin.taxonomy_search.find')" :aria-label="t('catalog::admin.taxonomy_search.find')" />
            <div class="w-48"><Select v-model="filters.days" :options="periodOptions" :aria-label="t('catalog::admin.taxonomy_search.period')" /></div>
            <div class="w-52"><Select v-model="filters.without_results" :options="resultOptions" :empty-label="t('catalog::admin.taxonomy_search.all')" :aria-label="t('catalog::admin.taxonomy_search.which')" /></div>
            <button type="submit" :class="secondaryButton">{{ t('catalog::admin.taxonomy_attributes.filter') }}</button>
        </ListFilterBar>

        <DataTable :columns="columns" :rows="terms" :row-key="(row) => row.term" :list="list" :empty-text="t('catalog::admin.taxonomy_search.empty')">
            <template #cell-results="{ row }">
                <span v-if="row.results === 0" class="font-medium text-red-700">{{ t('catalog::admin.taxonomy_search.no_results') }}</span>
                <template v-else>{{ row.results }}</template>
            </template>
        </DataTable>
        <Pagination :page="pagination" @change="search" @per-page-change="(size) => search(1, size)" />

        <AdminPanel as="form" class="mt-8 max-w-3xl p-4" @submit.prevent="form.put(synonymsUrl, { preserveScroll: true })">
            <FormField :label="t('catalog::admin.taxonomy_search.synonyms')" :hint="t('catalog::admin.taxonomy_search.synonyms_hint')" :error="form.errors.synonyms">
                <textarea v-model="form.synonyms" name="synonyms" rows="8" :class="inputClass" :disabled="!canManage" :placeholder="t('catalog::admin.taxonomy_search.synonyms_placeholder')" />
            </FormField>
            <AdminButton v-if="canManage" type="submit" class="mt-3" :disabled="form.processing">{{ t('catalog::admin.taxonomy_search.save') }}</AdminButton>
        </AdminPanel>
    </div>
</template>
