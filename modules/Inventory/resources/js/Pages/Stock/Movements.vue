<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import { useListQuery } from '@admin/list';
import { labelOptions, recordOptions } from '@admin/options';
import type { ListPageProps } from '@admin/types';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{
    baseUrl: string;
    backUrl: string;
    variant: { id: number; sku: string; product_code: string };
    filters: { location: number | null; type: string | null };
    locations: Array<{ id: number; label: string }>;
    types: Record<string, string>;
    pagination: ListPageProps;
    movements: Array<{
        id: number;
        at: string | null;
        location: string;
        type: string;
        on_hand_delta: number;
        reserved_delta: number;
        on_hand_after: number;
        reserved_after: number;
        reason: string | null;
        reference: string | null;
        reference_url: string | null;
        actor: string | null;
    }>;
}>();

const columns = [
    { key: 'at', label: t('inventory::admin.stock_movements.time'), class: 'text-xs' },
    { key: 'location', label: t('inventory::admin.stock_movements.warehouse'), class: 'font-mono text-xs' },
    { key: 'type', label: t('inventory::admin.stock_movements.type') },
    { key: 'on_hand', label: t('inventory::admin.stock_movements.stock') },
    { key: 'reserved', label: t('inventory::admin.stock_movements.reserved') },
    { key: 'reason', label: t('inventory::admin.stock_movements.reason_reference'), class: 'text-xs' },
    { key: 'actor', label: t('inventory::admin.stock_movements.performed'), class: 'text-xs' },
];
const location = ref<number | ''>(props.filters.location ?? '');
const type = ref<string>(props.filters.type ?? '');
const list = useListQuery(() => props.baseUrl, { keep: ['variant'] });
function visit(page = 1, perPage = props.pagination.per_page): void {
    list.visit({ variant: props.variant.id, location: location.value, type: type.value, page, per_page: perPage });
}
const signed = (value: number): string => (value > 0 ? `+${value}` : value === 0 ? '—' : String(value));
</script>

<template>
    <Head :title="t('inventory::admin.stock_movements.stock_history_sku', { sku: variant.sku })" />
    <PageHeader :back-url="backUrl" :title="t('inventory::admin.stock_movements.stock_history_sku_2', { sku: variant.sku })" :subtitle="t('inventory::admin.stock_movements.append_only_ledger')">
    </PageHeader>
    <div class="mb-4 flex flex-wrap gap-2">
        <div v-if="locations.length > 1" class="w-64"><Select v-model="location" :options="recordOptions(locations)" :empty-label="t('inventory::admin.stock_movements.all_warehouses')" :aria-label="t('inventory::admin.stock_movements.warehouse')" @change="visit()" /></div>
        <div class="w-56" data-movement-type><Select v-model="type" :options="labelOptions(types)" :empty-label="t('inventory::admin.stock_movements.all_types')" :aria-label="t('inventory::admin.stock_movements.type')" @change="visit()" /></div>
    </div>
    <DataTable :columns="columns" :rows="movements" :list="list" :empty-text="t('inventory::admin.stock_movements.no_movements_yet')">
        <template #cell-on_hand="{ row }">{{ signed(row.on_hand_delta) }} → {{ row.on_hand_after }}</template>
        <template #cell-reserved="{ row }">{{ signed(row.reserved_delta) }} → {{ row.reserved_after }}</template>
        <template #cell-reason="{ row }">
            {{ row.reason ?? '' }}
            <Link v-if="row.reference_url" :href="row.reference_url" class="font-mono text-indigo-600 hover:underline">{{ row.reference }}</Link>
            <span v-else class="font-mono text-slate-400">{{ row.reference ?? '' }}</span>
        </template>
        <template #cell-actor="{ row }">{{ row.actor ?? '—' }}</template>
    </DataTable>
    <Pagination :page="pagination" @change="visit" @per-page-change="(size) => visit(1, size)" />
</template>
