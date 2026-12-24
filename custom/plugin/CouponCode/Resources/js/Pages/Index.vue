<script setup lang="ts">
import { t } from '@admin/i18n';
import { useListQuery, type ListSortState } from '@admin/list';
import { filterChips } from '@admin/listFilters';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import Select from '@admin/Components/Select.vue';
import DataTable from '@admin/Components/DataTable.vue';
import MoneyText from '@admin/Components/MoneyText.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { inputClass, primaryButton } from '@admin/styles';
import type { ListPageProps } from '@admin/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

type State = 'running' | 'scheduled' | 'ended' | 'off';

interface Row {
    id: number;
    name: string;
    code: string | null;
    kind: 'shared' | 'template';
    offer: { percent?: number; max?: number | null; amount?: number; shipping?: boolean };
    min_subtotal: number | null;
    /** Tiền tệ của mọi số tiền trên dòng. */
    currency: string;
    used: number;
    discount_total: number;
    usage_limit: number | null;
    state: State;
    public: boolean;
    period: string[];
    edit_url: string;
}

/** Admin → Marketing → Mã giảm giá (vani.coupon-code): mỗi mã là một khuyến mãi cần nhập mã, tự đồng bộ ở Khuyến mãi. */
const props = defineProps<{
    filters: { q: string; state: string };
    sort: ListSortState | null;
    pagination: ListPageProps;
    coupons: Row[];
    couponUrls: { create: string };
    can: { manage: boolean };
}>();

const filters = reactive({ ...props.filters });
const page = usePage();
const list = useListQuery(() => page.url.split('?')[0]);
const search = (target = 1, perPage = props.pagination.per_page, sort = props.sort): void =>
    list.visit({ q: filters.q.trim(), state: filters.state, ...list.sortQuery(sort), page: target, per_page: perPage });
const states: State[] = ['running', 'scheduled', 'ended', 'off'];
const stateOptions = computed(() => states.map((value) => ({ value, label: t(`vani-coupon-code::admin.state.${value}`) })));
const chips = computed(() =>
    filterChips([
        { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.filters.q },
        { key: 'state', label: t('vani-coupon-code::admin.index.status'), value: props.filters.state, options: stateOptions.value },
    ]),
);
function removeFilter(key: string): void {
    filters[key as 'q' | 'state'] = '';
    search();
}

const tones: Record<State, 'success' | 'info' | 'neutral'> = { running: 'success', scheduled: 'info', ended: 'neutral', off: 'neutral' };
const columns = computed(() => [
    { key: 'name', label: t('vani-coupon-code::admin.index.coupon'), class: 'font-medium', sortable: true },
    { key: 'offer', label: t('vani-coupon-code::admin.index.offer') },
    { key: 'used', label: t('vani-coupon-code::admin.index.used'), align: 'right' as const },
    { key: 'discount_total', label: t('vani-coupon-code::admin.index.discount_total'), align: 'right' as const },
    { key: 'state', label: t('vani-coupon-code::admin.index.status') },
]);
</script>

<template>
    <div>
        <Head :title="t('vani-coupon-code::admin.index.title')" />
        <PageHeader :title="t('vani-coupon-code::admin.index.title')" :subtitle="t('vani-coupon-code::admin.index.subtitle')">
            <Link v-if="can.manage" :href="couponUrls.create" :class="primaryButton">{{ t('vani-coupon-code::admin.index.add') }}</Link>
        </PageHeader>
        <ListFilterBar :list="list" :chips="chips" role="search" @submit="search()" @remove="removeFilter">
            <input v-model="filters.q" type="search" :class="[inputClass, 'w-full sm:w-72']" :placeholder="t('vani-coupon-code::admin.index.search')" :aria-label="t('vani-coupon-code::admin.index.search')" />
            <div class="w-full sm:w-44"><Select v-model="filters.state" :options="stateOptions" :empty-label="t('vani-coupon-code::admin.index.all_states')" :aria-label="t('vani-coupon-code::admin.index.status')" @change="search()" /></div>
        </ListFilterBar>
        <DataTable :columns="columns" :rows="coupons" :list="list" :sort="sort" @sort="(next) => search(1, pagination.per_page, next)" :row-label="(row) => row.name" :row-url="(row) => row.edit_url" :empty-text="t('vani-coupon-code::admin.index.empty')">
            <template #cell-name="{ row }">
                <span class="font-medium">{{ row.name }}</span>
                <div class="font-mono text-xs text-slate-500">{{ row.code ?? t('vani-coupon-code::admin.index.template') }}</div>
                <div class="text-xs text-slate-400">{{ row.period.join(' → ') }}</div>
            </template>
            <template #cell-offer="{ row }">
                <span v-if="row.offer.shipping">
                    <template v-if="row.offer.max">{{ t('vani-coupon-code::admin.index.shipping') }} <MoneyText :currency="row.currency" :amount="row.offer.max" /></template>
                    <template v-else>{{ t('vani-coupon-code::admin.index.free_shipping') }}</template>
                </span>
                <span v-else-if="row.offer.percent !== undefined">{{ t('vani-coupon-code::admin.index.percent', { percent: row.offer.percent }) }}<template v-if="row.offer.max"> · {{ t('vani-coupon-code::admin.index.max') }} <MoneyText :currency="row.currency" :amount="row.offer.max" /></template></span>
                <span v-else>{{ t('vani-coupon-code::admin.index.amount') }} <MoneyText :currency="row.currency" :amount="row.offer.amount ?? 0" /></span>
                <div v-if="row.min_subtotal" class="text-xs text-slate-500">{{ t('vani-coupon-code::admin.index.min_subtotal') }} <MoneyText :currency="row.currency" :amount="row.min_subtotal" /></div>
            </template>
            <template #cell-used="{ row }">{{ row.used }}<span v-if="row.usage_limit"> / {{ row.usage_limit }}</span></template>
            <template #cell-discount_total="{ row }"><MoneyText :currency="row.currency" :amount="row.discount_total" /></template>
            <template #cell-state="{ row }">
                <StatusBadge :label="t(`vani-coupon-code::admin.state.${row.state}`)" :tone="tones[row.state]" />
                <span v-if="row.public" class="ms-2 text-xs text-slate-500">{{ t('vani-coupon-code::admin.index.public') }}</span>
            </template>
        </DataTable>
        <Pagination :page="pagination" @change="search" @per-page-change="(size) => search(1, size)" />
    </div>
</template>
