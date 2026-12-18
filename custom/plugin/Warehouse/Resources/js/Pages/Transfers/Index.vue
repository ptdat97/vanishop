<script setup lang="ts">
import { t } from '@admin/i18n';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { confirmAction } from '@admin/confirm';
import { useListQuery, type ListSortState } from '@admin/list';
import { filterChips } from '@admin/listFilters';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import { recordOptions } from '@admin/options';
import { inputClass, primaryButton, secondaryButton } from '@admin/styles';
import type { ListPageProps } from '@admin/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import type { WarehouseLabels } from '../../labels';

type TransferLine = { variant_id: number; quantity: number; received_quantity: number | null };
type Transfer = {
    id: number;
    public_id: string;
    from: string;
    to: string;
    status: string;
    note: string | null;
    reference: string | null;
    cancel_reason: string | null;
    items: number;
    at: string | null;
    lines: TransferLine[];
};

const props = defineProps<{
    baseUrl: string;
    labels: WarehouseLabels;
    locations: Array<{ id: number; code: string; name: string; external: boolean }>;
    filters: { q: string; status: string; location: number | null };
    sort: ListSortState | null;
    transfers: Transfer[];
    pagination: ListPageProps;
    canManage: boolean;
}>();

const filters = reactive({ ...props.filters });
const list = useListQuery(() => props.baseUrl);
const search = (page = 1, perPage = props.pagination.per_page, sort = props.sort): void =>
    list.visit({ q: filters.q.trim(), status: filters.status, location: filters.location, ...list.sortQuery(sort), page, per_page: perPage });
const statusOptions = computed(() => Object.entries(props.labels.transfer_status).map(([value, label]) => ({ value, label })));
const filterLocationOptions = computed(() => recordOptions(props.locations, (location) => `${location.code} — ${location.name}`));
const chips = computed(() =>
    filterChips([
        { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.filters.q },
        { key: 'status', label: t('vani-warehouse::admin.transfers_index.status'), value: props.filters.status, options: props.labels.transfer_status },
        { key: 'location', label: t('vani-warehouse::admin.transfers_index.location'), value: props.filters.location, options: filterLocationOptions.value },
    ]),
);
function removeFilter(key: string): void {
    Object.assign(filters, { [key]: key === 'location' ? null : '' });
    search();
}

const errors = computed(() => usePage().props.errors as Record<string, string>);
const internal = computed(() => props.locations.filter((location) => !location.external));
const locationOptions = computed(() => recordOptions(internal.value, (location) => `${location.code} — ${location.name}`));
const columns = [
    { key: 'public_id', label: t('vani-warehouse::admin.transfers_index.code'), sortable: true },
    { key: 'route', label: t('vani-warehouse::admin.transfers_index.route'), class: 'font-mono' },
    { key: 'status', label: t('vani-warehouse::admin.transfers_index.status') },
    { key: 'items', label: t('vani-warehouse::admin.transfers_index.lines'), class: 'text-xs' },
    { key: 'actions', label: '', align: 'right' as const, class: 'space-x-2' },
];
const tone = (status: string): 'neutral' | 'info' | 'success' | 'warning' | 'danger' =>
    (({ pending: 'warning', shipped: 'info', received: 'success', cancelled: 'danger' }) as const)[status as 'pending'] ?? 'neutral';

const form = useForm({
    from_location_id: internal.value[0]?.id ?? 0,
    to_location_id: internal.value[1]?.id ?? internal.value[0]?.id ?? 0,
    note: '',
    reference: '',
    lines: [{ sku: '', quantity: 1 }] as Array<{ sku: string; quantity: number }>,
});

function addLine(): void {
    form.lines.push({ sku: '', quantity: 1 });
}

function removeLine(index: number): void {
    if (form.lines.length > 1) form.lines.splice(index, 1);
}

function create(): void {
    form.post(props.baseUrl, { preserveScroll: true, onSuccess: () => form.reset('note', 'reference') });
}

function ship(id: number): void {
    router.post(`${props.baseUrl}/${id}/ship`, {}, { preserveScroll: true });
}

function receive(id: number): void {
    router.post(`${props.baseUrl}/${id}/receive`, {}, { preserveScroll: true });
}

async function cancel(id: number): Promise<void> {
    const reason = await confirmAction({ title: t('vani-warehouse::admin.transfers_index.cancel_transfer'), confirmLabel: t('vani-warehouse::admin.transfers_index.cancel_transfer_2'), tone: 'danger', reason: { label: t('vani-warehouse::admin.transfers_index.reason_cancelling_transfer'), required: true } });
    if (reason !== false) {
        router.post(`${props.baseUrl}/${id}/cancel`, { reason }, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('vani-warehouse::admin.transfers_index.stock_transfers')" />
    <PageHeader :title="t('vani-warehouse::admin.transfers_index.stock_transfers')" :subtitle="t('vani-warehouse::admin.transfers_index.pending_shipped_received_when_shipped')" />


    <form v-if="canManage" class="mb-6 grid gap-3 rounded-lg border border-slate-200 bg-white p-5" @submit.prevent="create">
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="text-sm">
                <span class="mb-1 block text-slate-500">{{ t('vani-warehouse::admin.transfers_index.from') }}</span>
                <Select v-model="form.from_location_id" :options="locationOptions" />
            </label>
            <label class="text-sm">
                <span class="mb-1 block text-slate-500">{{ t('vani-warehouse::admin.transfers_index.text') }}</span>
                <Select v-model="form.to_location_id" :options="locationOptions" />
            </label>
        </div>
        <p v-if="!internal.length" class="text-sm text-amber-700">{{ t('vani-warehouse::admin.transfers_index.no_warehouse_managed_vanishop_transfer') }}</p>

        <div class="grid gap-2">
            <div v-for="(line, index) in form.lines" :key="index" class="flex gap-2">
                <input v-model="line.sku" :class="inputClass" :placeholder="t('vani-warehouse::admin.transfers_index.sku_placeholder')" />
                <input v-model.number="line.quantity" :class="inputClass" type="number" min="1" class="max-w-28" />
                <button type="button" :class="secondaryButton" @click="removeLine(index)">{{ t('vani-warehouse::admin.transfers_index.delete') }}</button>
            </div>
            <p v-for="(error, key) in form.errors" :key="key" class="text-sm text-red-600">{{ error }}</p>
            <div class="flex gap-2">
                <button type="button" :class="secondaryButton" @click="addLine">{{ t('vani-warehouse::admin.transfers_index.line') }}</button>
                <input v-model="form.reference" :class="inputClass" :placeholder="t('vani-warehouse::admin.transfers_index.reference_optional')" />
                <input v-model="form.note" :class="inputClass" :placeholder="t('vani-warehouse::admin.transfers_index.note_optional')" />
                <button type="submit" :class="primaryButton" :disabled="form.processing">{{ t('vani-warehouse::admin.transfers_index.create_transfer') }}</button>
            </div>
        </div>
    </form>

    <ListFilterBar :list="list" :chips="chips" role="search" @submit="search()" @remove="removeFilter">
        <input v-model="filters.q" type="search" :class="[inputClass, 'w-full sm:w-64']" :placeholder="t('vani-warehouse::admin.transfers_index.search')" :aria-label="t('vani-warehouse::admin.transfers_index.search')" />
        <div class="w-full sm:w-44"><Select v-model="filters.status" :options="statusOptions" :empty-label="t('vani-warehouse::admin.transfers_index.all_statuses')" :aria-label="t('vani-warehouse::admin.transfers_index.status')" @change="search()" /></div>
        <div class="w-full sm:w-56"><Select v-model="filters.location" :options="filterLocationOptions" :empty-label="t('vani-warehouse::admin.transfers_index.all_locations')" :empty-value="null" :aria-label="t('vani-warehouse::admin.transfers_index.location')" @change="search()" /></div>
    </ListFilterBar>
    <DataTable :columns="columns" :rows="transfers" :list="list" :sort="sort" @sort="(next) => search(1, pagination.per_page, next)" :row-class="() => 'align-top'" :row-label="(transfer) => transfer.public_id" :empty-text="t('vani-warehouse::admin.transfers_index.no_stock_transfers_yet')">
        <template #cell-public_id="{ row }">
            <div class="font-mono text-xs">{{ row.public_id }}</div>
            <div class="text-xs text-slate-400">{{ row.at }}</div>
        </template>
        <template #cell-route="{ row }">{{ row.from }} → {{ row.to }}</template>
        <template #cell-status="{ row }">
            <StatusBadge :label="labels.transfer_status[row.status] ?? row.status" :tone="tone(row.status)" />
            <div v-if="row.cancel_reason" class="mt-1 text-xs text-red-600">{{ row.cancel_reason }}</div>
        </template>
        <template #cell-items="{ row }">{{ t('vani-warehouse::admin.transfers_index.items_products', { items: row.items }) }}</template>
        <template #cell-actions="{ row }">
            <template v-if="canManage">
                <button v-if="row.status === 'pending'" type="button" :class="secondaryButton" class="!px-2 !py-1 text-xs" @click="ship(row.id)">{{ t('vani-warehouse::admin.transfers_index.ship') }}</button>
                <button v-if="row.status === 'shipped'" type="button" :class="secondaryButton" class="!px-2 !py-1 text-xs" @click="receive(row.id)">{{ t('vani-warehouse::admin.transfers_index.receive') }}</button>
                <button v-if="row.status === 'pending' || row.status === 'shipped'" type="button" class="text-xs text-red-600 hover:underline" @click="cancel(row.id)">{{ t('vani-warehouse::admin.transfers_index.cancel') }}</button>
            </template>
        </template>
    </DataTable>
    <Pagination :page="pagination" @change="search" @per-page-change="(size) => search(1, size)" />
</template>
