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

type State = 'draft' | 'scheduled' | 'running' | 'waiting' | 'ended' | 'stopped';

interface Row {
    id: number;
    name: string;
    template: string;
    state: State;
    period: string[];
    recurring: boolean;
    items_count: number;
    sold: number | null;
    quota: number | null;
    edit_url: string;
}

/** Admin → Marketing → Chiến dịch giá (vani.pricing-campaign). */
const props = defineProps<{
    filters: { q: string; state: string };
    sort: ListSortState | null;
    pagination: ListPageProps;
    campaigns: Row[];
    urls: { create: string; storefront: string };
    can: { manage: boolean };
}>();

const filters = reactive({ ...props.filters });
const page = usePage();
const list = useListQuery(() => page.url.split('?')[0]);
const search = (target = 1, perPage = props.pagination.per_page, sort = props.sort): void =>
    list.visit({ q: filters.q.trim(), state: filters.state, ...list.sortQuery(sort), page: target, per_page: perPage });
const stateOptions = computed(() => (['running', 'scheduled', 'ended', 'draft', 'stopped'] as const).map((value) => ({ value, label: t(`vani-pricing-campaign::admin.state.${value}`) })));
const chips = computed(() =>
    filterChips([
        { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.filters.q },
        { key: 'state', label: t('vani-pricing-campaign::admin.index.status'), value: props.filters.state, options: stateOptions.value },
    ]),
);
function removeFilter(key: string): void {
    filters[key as 'q' | 'state'] = '';
    search();
}

const tones: Record<State, 'success' | 'info' | 'warning' | 'neutral' | 'danger'> = { running: 'success', scheduled: 'info', waiting: 'warning', draft: 'neutral', ended: 'neutral', stopped: 'danger' };
const columns = computed(() => [
    { key: 'name', label: t('vani-pricing-campaign::admin.index.campaign'), class: 'font-medium', sortable: true },
    { key: 'items_count', label: t('vani-pricing-campaign::admin.index.products'), align: 'right' as const },
    { key: 'sold', label: t('vani-pricing-campaign::admin.index.sold'), align: 'right' as const },
    { key: 'state', label: t('vani-pricing-campaign::admin.index.status') },
]);
</script>

<template>
    <div>
        <Head :title="t('vani-pricing-campaign::admin.index.title')" />
        <PageHeader :title="t('vani-pricing-campaign::admin.index.title')" :subtitle="t('vani-pricing-campaign::admin.index.subtitle')">
            <a :href="urls.storefront" :class="secondaryButton">{{ t('vani-pricing-campaign::admin.index.view_page') }}</a>
            <Link v-if="can.manage" :href="urls.create" :class="primaryButton">{{ t('vani-pricing-campaign::admin.index.add') }}</Link>
        </PageHeader>
        <ListFilterBar :list="list" :chips="chips" role="search" @submit="search()" @remove="removeFilter">
            <input v-model="filters.q" type="search" :class="[inputClass, 'w-full sm:w-72']" :placeholder="t('vani-pricing-campaign::admin.index.search')" :aria-label="t('vani-pricing-campaign::admin.index.search')" />
            <div class="w-full sm:w-44"><Select v-model="filters.state" :options="stateOptions" :empty-label="t('vani-pricing-campaign::admin.index.all_states')" :aria-label="t('vani-pricing-campaign::admin.index.status')" @change="search()" /></div>
        </ListFilterBar>
        <DataTable :list="list" :sort="sort" @sort="(next) => search(1, pagination.per_page, next)" :columns="columns" :rows="campaigns" :row-label="(row) => row.name" :row-url="(row) => row.edit_url" :empty-text="t('vani-pricing-campaign::admin.index.empty')">
            <template #cell-name="{ row }">
                <span class="font-medium">{{ row.name }}</span>
                <div class="text-xs text-slate-500">{{ t(`vani-pricing-campaign::admin.template.${row.template}`) }}<template v-if="row.recurring"> · {{ t('vani-pricing-campaign::admin.index.recurring') }}</template></div>
                <div class="text-xs text-slate-400">{{ row.period.join(' → ') }}</div>
            </template>
            <template #cell-sold="{ row }">{{ row.sold ?? '—' }}<span v-if="row.quota"> / {{ row.quota }}</span></template>
            <template #cell-state="{ row }"><StatusBadge :label="t(`vani-pricing-campaign::admin.state.${row.state}`)" :tone="tones[row.state]" /></template>
        </DataTable>
        <Pagination :page="pagination" @change="search" @per-page-change="(size) => search(1, size)" />
    </div>
</template>
