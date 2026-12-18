<script setup lang="ts">
import { t } from '@admin/i18n';
import { useListQuery, type ListSortState } from '@admin/list';
import { filterChips } from '@admin/listFilters';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import Select from '@admin/Components/Select.vue';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import type { ListPageProps } from '@admin/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

interface Row {
    id: number;
    name: string;
    slug: string;
    items_count: number;
    discount_percent: number;
    active: boolean;
    running: boolean;
    period: string[];
    edit_url: string;
    promotion_url: string | null;
}

/** Admin → Sản phẩm → Combo (vani.bundles): mỗi combo là một khuyến mãi tự đồng bộ ở Khuyến mãi. */
const props = defineProps<{
    filters: { q: string; state: string };
    sort: ListSortState | null;
    pagination: ListPageProps;
    bundles: Row[];
    bundleUrls: { create: string; storefront: string };
    can: { manage: boolean };
}>();

const filters = reactive({ ...props.filters });
const page = usePage();
const list = useListQuery(() => page.url.split('?')[0]);
const search = (target = 1, perPage = props.pagination.per_page, sort = props.sort): void =>
    list.visit({ q: filters.q.trim(), state: filters.state, ...list.sortQuery(sort), page: target, per_page: perPage });
const stateOptions = computed(() => [
    { value: 'running', label: t('vani-bundles::admin.index.running') },
    { value: 'outside_period', label: t('vani-bundles::admin.index.outside_period') },
    { value: 'off', label: t('vani-bundles::admin.index.off') },
]);
const chips = computed(() =>
    filterChips([
        { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.filters.q },
        { key: 'state', label: t('vani-bundles::admin.index.status'), value: props.filters.state, options: stateOptions.value },
    ]),
);
function removeFilter(key: string): void {
    filters[key as 'q' | 'state'] = '';
    search();
}

const columns = computed(() => [
    { key: 'name', label: t('vani-bundles::admin.index.bundle'), class: 'font-medium', sortable: true },
    { key: 'items_count', label: t('vani-bundles::admin.index.products'), align: 'right' as const },
    { key: 'discount_percent', label: t('vani-bundles::admin.index.discount'), align: 'right' as const, sortable: true },
    { key: 'status', label: t('vani-bundles::admin.index.status') },
]);
</script>

<template>
    <div>
        <Head :title="t('vani-bundles::admin.index.title')" />
        <PageHeader :title="t('vani-bundles::admin.index.title')" :subtitle="t('vani-bundles::admin.index.subtitle')">
            <a :href="bundleUrls.storefront" :class="secondaryButton">{{ t('vani-bundles::admin.index.view_page') }}</a>
            <Link v-if="can.manage" :href="bundleUrls.create" :class="primaryButton">{{ t('vani-bundles::admin.index.add') }}</Link>
        </PageHeader>
        <ListFilterBar :list="list" :chips="chips" role="search" @submit="search()" @remove="removeFilter">
            <input v-model="filters.q" type="search" :class="[inputClass, 'w-full sm:w-72']" :placeholder="t('vani-bundles::admin.index.search')" :aria-label="t('vani-bundles::admin.index.search')" />
            <div class="w-full sm:w-48"><Select v-model="filters.state" :options="stateOptions" :empty-label="t('vani-bundles::admin.index.all_states')" :aria-label="t('vani-bundles::admin.index.status')" @change="search()" /></div>
        </ListFilterBar>
        <DataTable :list="list" :sort="sort" @sort="(next) => search(1, pagination.per_page, next)" :columns="columns" :rows="bundles" :row-label="(row) => row.name" :row-url="(row) => row.edit_url" :empty-text="t('vani-bundles::admin.index.empty')">
            <template #cell-name="{ row }">
                <span class="font-medium">{{ row.name }}</span>
                <div class="text-xs text-slate-400">{{ row.period.join(' → ') }}</div>
            </template>
            <template #cell-discount_percent="{ row }">{{ row.discount_percent }}%</template>
            <template #cell-status="{ row }">
                <StatusBadge :label="row.running ? t('vani-bundles::admin.index.running') : row.active ? t('vani-bundles::admin.index.outside_period') : t('vani-bundles::admin.index.off')" :tone="row.running ? 'success' : 'neutral'" />
                <Link v-if="row.promotion_url" :href="row.promotion_url" class="ms-2 text-xs text-indigo-600 hover:underline">{{ t('vani-bundles::admin.index.promotion') }}</Link>
            </template>
        </DataTable>
        <Pagination :page="pagination" @change="search" @per-page-change="(size) => search(1, size)" />
    </div>
</template>
