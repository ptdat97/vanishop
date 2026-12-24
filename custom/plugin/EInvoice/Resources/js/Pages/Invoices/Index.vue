<script setup lang="ts">
import { t } from '@admin/i18n';
import { useListQuery } from '@admin/list';
import DataTable from '@admin/Components/DataTable.vue';
import MoneyText from '@admin/Components/MoneyText.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import type { ListPageProps } from '@admin/types';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { compactButton, inputClass, secondaryButton } from '@admin/styles';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

type Row = {
    id: number;
    order_number: string;
    order_url: string;
    kind: string;
    status: string;
    buyer: string;
    tax_code: string | null;
    label: string;
    provider: string | null;
    total: number;
    /** null khi hoá đơn chưa dựng số liệu. */
    currency: string | null;
    error: string | null;
    issued_at: string | null;
    created_at: string | null;
};

const props = defineProps<{
    labels: { status: Record<string, string>; kind: Record<string, string> };
    filters: { status: string | null; q: string };
    invoices: Row[];
    pagination: ListPageProps;
    counts: Record<string, number>;
}>();

const q = ref(props.filters.q);
const columns = [
    { key: 'order', label: t('vani-einvoice::admin.invoices_index.order') },
    { key: 'status', label: t('vani-einvoice::admin.invoices_index.status') },
    { key: 'buyer', label: t('vani-einvoice::admin.invoices_index.buyer') },
    { key: 'number', label: t('vani-einvoice::admin.invoices_index.number'), class: 'font-mono text-xs' },
    { key: 'total', label: t('vani-einvoice::admin.invoices_index.total'), align: 'right' as const },
];
const tone = (status: string): 'neutral' | 'info' | 'success' | 'warning' | 'danger' =>
    (({ pending: 'warning', issuing: 'info', issued: 'success', failed: 'danger', cancelled: 'neutral', replaced: 'neutral' }) as const)[status as 'pending'] ?? 'neutral';

// Nút trạng thái là tab: "Xoá bộ lọc" giữ tab đang chọn.
const list = useListQuery(() => window.location.pathname, { keep: ['status'] });

function load(params: Record<string, string | number | null>): void {
    list.visit({ status: props.filters.status, q: q.value, ...params });
}
</script>

<template>
    <Head :title="t('vani-einvoice::admin.invoices_index.title')" />
    <PageHeader :title="t('vani-einvoice::admin.invoices_index.title')" :subtitle="t('vani-einvoice::admin.invoices_index.subtitle')" />

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <button type="button" :class="[secondaryButton, compactButton]" :aria-pressed="!filters.status" @click="load({ status: null, page: 1 })">
            {{ t('vani-einvoice::admin.invoices_index.all') }}
        </button>
        <button v-for="(label, status) in labels.status" :key="status" type="button" :class="[secondaryButton, compactButton]" :aria-pressed="filters.status === status" @click="load({ status, page: 1 })">
            {{ label }} <span class="text-slate-400">({{ counts[status] ?? 0 }})</span>
        </button>
        <form class="ml-auto" @submit.prevent="load({ page: 1 })">
            <input v-model="q" :class="inputClass" :placeholder="t('vani-einvoice::admin.invoices_index.search')" />
        </form>
    </div>

    <DataTable :columns="columns" :rows="invoices" :list="list" :row-class="() => 'align-top'" :row-label="(row) => row.order_number" :empty-text="t('vani-einvoice::admin.invoices_index.empty')">
        <template #cell-order="{ row }">
            <Link :href="row.order_url" class="font-mono text-sm text-indigo-600 hover:underline">{{ row.order_number }}</Link>
            <div class="text-xs text-slate-400">{{ labels.kind[row.kind] ?? row.kind }} · {{ row.created_at }}</div>
        </template>
        <template #cell-status="{ row }">
            <StatusBadge :label="labels.status[row.status] ?? row.status" :tone="tone(row.status)" />
            <div v-if="row.error" class="mt-1 max-w-xs text-xs text-amber-700">{{ row.error }}</div>
        </template>
        <template #cell-buyer="{ row }">
            <div>{{ row.buyer }}</div>
            <div v-if="row.tax_code" class="text-xs text-slate-500">{{ t('vani-einvoice::admin.invoices_index.tax_code', { code: row.tax_code }) }}</div>
        </template>
        <template #cell-number="{ row }">
            <div>{{ row.label || '—' }}</div>
            <div v-if="row.issued_at" class="text-slate-400">{{ row.issued_at }}</div>
        </template>
        <template #cell-total="{ row }">
            <MoneyText :amount="row.kind === 'adjustment' ? -row.total : row.total" :currency="row.currency" />
        </template>
    </DataTable>
    <Pagination :page="pagination" @change="(page) => load({ page })" @per-page-change="(size) => load({ page: 1, per_page: size })" />
</template>
