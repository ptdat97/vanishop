<script setup lang="ts">
import { t } from '@admin/i18n';
import { useListQuery } from '@admin/list';
import { confirmAction } from '@admin/confirm';
import AdminButton from '@admin/Components/AdminButton.vue';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import type { ListPageProps } from '@admin/types';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Status = 'waiting' | 'notified' | 'cancelled' | 'expired' | 'discontinued';

interface Row {
    id: number;
    /** Đã che một phần; rỗng khi liên hệ đã xoá. */
    contact: string;
    status: Status;
    created_at: string;
    closed_at: string | null;
    converted: boolean;
    cancel_url: string | null;
}

const props = defineProps<{
    variant: { name: string; options: string; sku: string; in_stock: boolean; waiting: number };
    pagination: ListPageProps;
    subscriptions: Row[];
    urls: { index: string; notify: string };
}>();

const page = usePage();
const list = useListQuery(() => page.url.split('?')[0]);
const visit = (target = 1, perPage = props.pagination.per_page): void => list.visit({ page: target, per_page: perPage });
const title = computed(() => (props.variant.options ? `${props.variant.name} · ${props.variant.options}` : props.variant.name));
const tones: Record<Status, 'info' | 'success' | 'neutral'> = { waiting: 'info', notified: 'success', cancelled: 'neutral', expired: 'neutral', discontinued: 'neutral' };
const columns = computed(() => [
    { key: 'contact', label: t('vani-back-in-stock::admin.show.contact'), class: 'font-medium' },
    { key: 'status', label: t('vani-back-in-stock::admin.show.status') },
    { key: 'created_at', label: t('vani-back-in-stock::admin.show.created_at') },
    { key: 'closed_at', label: t('vani-back-in-stock::admin.show.closed_at') },
    { key: 'actions', label: '', align: 'right' as const },
]);

const busy = ref(false);
const options = { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };
async function notify(): Promise<void> {
    if ((await confirmAction({ title: t('vani-back-in-stock::admin.show.notify'), message: t('vani-back-in-stock::admin.show.notify_confirm') })) !== false) {
        router.post(props.urls.notify, {}, options);
    }
}
async function cancel(row: Row): Promise<void> {
    if (row.cancel_url && (await confirmAction({ title: t('vani-back-in-stock::admin.show.cancel'), message: t('vani-back-in-stock::admin.show.cancel_confirm'), tone: 'danger' })) !== false) {
        router.delete(row.cancel_url, options);
    }
}
</script>

<template>
    <div>
        <Head :title="title" />
        <PageHeader :title="title" :subtitle="variant.sku" :back-url="urls.index">
            <template #badges><StatusBadge :label="t('vani-back-in-stock::admin.show.waiting', { count: variant.waiting })" tone="info" /></template>
            <AdminButton v-if="variant.waiting && variant.in_stock" variant="primary" :disabled="busy" @click="notify">{{ t('vani-back-in-stock::admin.show.notify') }}</AdminButton>
        </PageHeader>
        <DataTable :columns="columns" :rows="subscriptions" :list="list" :row-label="(row) => row.contact" :empty-text="t('vani-back-in-stock::admin.show.empty')">
            <template #cell-contact="{ row }">{{ row.contact || t('vani-back-in-stock::admin.show.contact_removed') }}</template>
            <template #cell-status="{ row }">
                <StatusBadge :label="t(`vani-back-in-stock::admin.status.${row.status}`)" :tone="tones[row.status]" />
                <span v-if="row.converted" class="ms-2 text-xs text-slate-500">{{ t('vani-back-in-stock::admin.show.converted') }}</span>
            </template>
            <template #cell-closed_at="{ row }">{{ row.closed_at ?? '—' }}</template>
            <template #cell-actions="{ row }">
                <AdminButton v-if="row.cancel_url" variant="danger-text" :disabled="busy" @click="cancel(row)">{{ t('vani-back-in-stock::admin.show.cancel') }}</AdminButton>
            </template>
        </DataTable>
        <Pagination :page="pagination" @change="visit" @per-page-change="(size) => visit(1, size)" />
    </div>
</template>
