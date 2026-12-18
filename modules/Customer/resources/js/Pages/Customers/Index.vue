<script setup lang="ts">
import { t } from '@admin/i18n';
import { useListQuery, type ListSortState } from '@admin/list';
import DataTable from '@admin/Components/DataTable.vue';
import ExtensionFilters from '@admin/Components/Extensions/ExtensionFilters.vue';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import { extensionChips, filterChips } from '@admin/listFilters';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import { codeOptions, recordOptions } from '@admin/options';
import { inputClass, secondaryButton } from '@admin/styles';
import type { ExtensionList, ListPageProps } from '@admin/types';
import { Head } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

type CustomerFilters = { q: string; status: string; group: number | null; tag: string };
const props = defineProps<{
    baseUrl: string;
    labels: { customer_status: Record<string, string> };
    filters: { q: string | null; status: string | null; group: number | null; tag: string | null };
    statuses: string[];
    groups: Array<{ id: number; code: string; name: string }>;
    customers: Array<{
        id: string;
        ref: number;
        phone: string | null;
        email: string | null;
        full_name: string | null;
        status: string;
        registered: boolean;
        created_at: string | null;
        group: string | null;
    }>;
    pagination: ListPageProps;
    sort: ListSortState | null;
    extensions: Omit<ExtensionList, 'actions'>;
}>();

const columns = [
    { key: 'full_name', label: t('customer::admin.customers_index.customer'), sortable: true },
    { key: 'phone', label: t('customer::admin.customers_index.phone'), class: 'font-mono text-xs' },
    { key: 'email', label: 'Email', class: 'text-xs' },
    { key: 'registered', label: t('customer::admin.customers_index.type'), class: 'text-xs' },
    { key: 'group', label: t('customer::admin.customers_index.group'), class: 'text-xs' },
    { key: 'created_at', label: t('customer::admin.customers_index.created'), class: 'text-xs', sortable: true },
];
const list = useListQuery(() => props.baseUrl);
const filters = reactive<CustomerFilters>({
    q: props.filters.q ?? '',
    status: props.filters.status ?? '',
    group: props.filters.group,
    tag: props.filters.tag ?? '',
});
const ext = reactive<Record<string, string>>({ ...props.extensions.filterValues });
const chips = computed(() => [
    ...filterChips([
        { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.filters.q },
        { key: 'status', label: t('customer::admin.customers_index.status'), value: props.filters.status, options: props.labels.customer_status },
        { key: 'group', label: t('customer::admin.customers_index.customer_groups'), value: props.filters.group, options: recordOptions(props.groups, (group) => group.name) },
        { key: 'tag', label: 'Tag', value: props.filters.tag },
    ]),
    ...extensionChips(props.extensions.filters, props.extensions.filterValues),
]);

function search(page?: number, pageSize = props.pagination.per_page, sort = props.sort): void {
    list.visit({ ...filters, ext: { ...ext }, ...list.sortQuery(sort), page, per_page: pageSize });
}

function removeFilter(key: string): void {
    if (key.startsWith('ext.')) {
        ext[key.slice(4)] = '';
    } else {
        Object.assign(filters, { [key]: key === 'group' ? null : '' });
    }
    search();
}

function customerUrl(customer: { id: string }): string {
    return `${props.baseUrl}/${customer.id}${window.location.search}`;
}

function changePageSize(pageSize: number): void {
    search(1, pageSize);
}
</script>

<template>
    <Head :title="t('customer::admin.customers_index.customers')" />
    <PageHeader :title="t('customer::admin.customers_index.customers')" :subtitle="t('customer::admin.customers_index.total_customers', { total: pagination.total })">
    </PageHeader>

    <ListFilterBar :list="list" :chips="chips" @submit="search()" @remove="removeFilter">
        <input v-model="filters.q" :class="[inputClass, 'w-72']" :placeholder="t('customer::admin.customers_index.phone_email_name_customer_id')" :aria-label="t('customer::admin.customers_index.search_customers')" />
        <div class="w-48">
            <Select v-model="filters.status" :options="codeOptions(statuses, labels.customer_status)" :empty-label="t('customer::admin.customers_index.all_statuses')" :aria-label="t('customer::admin.customers_index.status')" />
        </div>
        <div class="w-44">
            <Select v-model="filters.group" :options="recordOptions(groups, (group) => group.name)" :empty-label="t('customer::admin.customers_index.all_groups')" :empty-value="null" :aria-label="t('customer::admin.customers_index.customer_groups')" />
        </div>
        <input v-model="filters.tag" :class="[inputClass, 'w-36']" placeholder="Tag" :aria-label="t('customer::admin.customers_index.customer_tag')" />
        <ExtensionFilters v-model="ext" :filters="extensions.filters" />
        <button type="submit" :class="secondaryButton">{{ t('customer::admin.customers_index.apply') }}</button>
    </ListFilterBar>

    <DataTable :columns="columns" :rows="customers" :sort="sort" :list="list" @sort="(next) => search(1, pagination.per_page, next)" :extensions="{ ...extensions, actions: [] }" :extension-id="(customer) => customer.ref" :row-label="(customer) => customer.id" :row-url="customerUrl" :empty-text="t('customer::admin.customers_index.no_customers')">
        <template #cell-full_name="{ row }">
            <span class="font-medium">{{ row.full_name ?? t('customer::admin.customers_index.no_name_yet') }}</span>
            <div class="font-mono text-xs text-slate-400">
                {{ row.id }}<span v-if="row.status !== 'active'"> · {{ labels.customer_status[row.status] ?? row.status }}</span>
            </div>
        </template>
        <template #cell-phone="{ row }">{{ row.phone ?? '—' }}</template>
        <template #cell-email="{ row }">{{ row.email ?? '—' }}</template>
        <template #cell-registered="{ row }">{{ row.registered ? t('customer::admin.customers_index.account') : t('customer::admin.customers_index.guest') }}</template>
        <template #cell-group="{ row }">{{ row.group ?? '—' }}</template>
    </DataTable>

    <Pagination :page="pagination" @change="search($event)" @per-page-change="changePageSize" />
</template>
