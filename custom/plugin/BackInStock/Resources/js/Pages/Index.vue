<script setup lang="ts">
import { t } from '@admin/i18n';
import { useListQuery, type ListSortState } from '@admin/list';
import { filterChips } from '@admin/listFilters';
import DataTable from '@admin/Components/DataTable.vue';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import { inputClass, secondaryButton } from '@admin/styles';
import type { ListPageProps } from '@admin/types';
import { Head, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

type Option = { value: string; label: string };
type FilterKey = 'q' | 'brand' | 'category';

interface Row {
    id: number;
    sku: string;
    product: string;
    options: string;
    /** null: sản phẩm không theo dõi tồn. */
    available: number | null;
    waiting: number;
    oldest_at: string | null;
    notified: number;
    converted: number;
    url: string | null;
}

/** Admin → Khách chờ hàng (vani.back-in-stock): SKU nào nhiều khách chờ để ưu tiên nhập. Không hiện liên hệ của khách. */
const props = defineProps<{
    filters: Record<FilterKey, string>;
    sort: ListSortState | null;
    pagination: ListPageProps;
    rows: Row[];
    brands: Option[];
    categories: Option[];
    exportUrl: string;
}>();

const filters = reactive({ ...props.filters });
const page = usePage();
const list = useListQuery(() => page.url.split('?')[0]);
const search = (target = 1, perPage = props.pagination.per_page, sort = props.sort): void =>
    list.visit({ q: filters.q.trim(), brand: filters.brand, category: filters.category, ...list.sortQuery(sort), page: target, per_page: perPage });
const chips = computed(() =>
    filterChips([
        { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.filters.q },
        { key: 'brand', label: t('vani-back-in-stock::admin.index.brand'), value: props.filters.brand, options: props.brands },
        { key: 'category', label: t('vani-back-in-stock::admin.index.category'), value: props.filters.category, options: props.categories },
    ]),
);
function removeFilter(key: string): void {
    filters[key as FilterKey] = '';
    search();
}

const columns = computed(() => [
    { key: 'product', label: t('vani-back-in-stock::admin.index.product'), class: 'font-medium' },
    { key: 'available', label: t('vani-back-in-stock::admin.index.available'), align: 'right' as const },
    { key: 'waiting', label: t('vani-back-in-stock::admin.index.waiting'), align: 'right' as const, sortable: true },
    { key: 'oldest', label: t('vani-back-in-stock::admin.index.oldest'), sortable: true },
    { key: 'notified', label: t('vani-back-in-stock::admin.index.notified'), align: 'right' as const, sortable: true },
    { key: 'converted', label: t('vani-back-in-stock::admin.index.converted'), align: 'right' as const, sortable: true },
]);
</script>

<template>
    <div>
        <Head :title="t('vani-back-in-stock::admin.index.title')" />
        <PageHeader :title="t('vani-back-in-stock::admin.index.title')" :subtitle="t('vani-back-in-stock::admin.index.subtitle')">
            <a :href="exportUrl" :class="secondaryButton">{{ t('vani-back-in-stock::admin.index.export') }}</a>
        </PageHeader>
        <ListFilterBar :list="list" :chips="chips" role="search" @submit="search()" @remove="removeFilter">
            <input v-model="filters.q" type="search" :class="[inputClass, 'w-full sm:w-72']" :placeholder="t('vani-back-in-stock::admin.index.search')" :aria-label="t('vani-back-in-stock::admin.index.search')" />
            <div class="w-full sm:w-44"><Select v-model="filters.brand" :options="brands" :empty-label="t('vani-back-in-stock::admin.index.all_brands')" :aria-label="t('vani-back-in-stock::admin.index.brand')" @change="search()" /></div>
            <div class="w-full sm:w-44"><Select v-model="filters.category" :options="categories" :empty-label="t('vani-back-in-stock::admin.index.all_categories')" :aria-label="t('vani-back-in-stock::admin.index.category')" @change="search()" /></div>
        </ListFilterBar>
        <DataTable :columns="columns" :rows="rows" :list="list" :sort="sort" @sort="(next) => search(1, pagination.per_page, next)" :row-label="(row) => row.sku" :row-url="(row) => row.url" :empty-text="t('vani-back-in-stock::admin.index.empty')">
            <template #cell-product="{ row }">
                <span class="font-medium">{{ row.product }}</span>
                <span v-if="row.options"> · {{ row.options }}</span>
                <div class="font-mono text-xs text-slate-500">{{ row.sku }}</div>
            </template>
            <template #cell-available="{ row }">{{ row.available ?? t('vani-back-in-stock::admin.index.untracked') }}</template>
            <template #cell-oldest="{ row }">{{ row.oldest_at ?? '—' }}</template>
            <template #cell-converted="{ row }">
                {{ row.converted }}<span v-if="row.notified" class="text-slate-500"> ({{ Math.round((row.converted / row.notified) * 100) }}%)</span>
            </template>
        </DataTable>
        <Pagination :page="pagination" @change="search" @per-page-change="(size) => search(1, size)" />
    </div>
</template>
