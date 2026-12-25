<script setup lang="ts">
import { t } from '@admin/i18n';
import { useListQuery, type ListSortState } from '@admin/list';
import AdminButton from '@admin/Components/AdminButton.vue';
import { confirmAction } from '@admin/confirm';
import DataTable from '@admin/Components/DataTable.vue';
import ListFilterBar from '@admin/Components/ListFilterBar.vue';
import { filterChips } from '@admin/listFilters';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import type { ListPageProps } from '@admin/types';
import Select from '@admin/Components/Select.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { codeOptions } from '@admin/options';
import { inputClass, secondaryButton } from '@admin/styles';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const props = defineProps<{
    baseUrl: string;
    labels: { log_status: Record<string, string> };
    typeLabels: Record<string, string>;
    filters: { status: string | null; q: string };
    sort: ListSortState | null;
    statuses: string[];
    logs: Array<{
        id: number;
        type: string;
        channel: string;
        recipient: string;
        status: string;
        attempts: number;
        error: string | null;
        subject: string | null;
        created_at: string;
        sent_at: string | null;
    }>;
    pagination: ListPageProps;
    can: { resend: boolean };
}>();

const columns = [
    { key: 'created_at', label: t('notification::admin.logs_index.time'), class: 'text-xs', sortable: true },
    { key: 'type', label: t('notification::admin.logs_index.type_channel'), class: 'font-mono text-xs' },
    { key: 'recipient', label: t('notification::admin.logs_index.recipient'), class: 'font-mono text-xs' },
    { key: 'status', label: t('notification::admin.logs_index.status'), sortable: true },
    { key: 'error', label: t('notification::admin.logs_index.error'), class: 'max-w-xs text-xs break-words text-red-700' },
];
const tone = (status: string): 'neutral' | 'info' | 'success' | 'warning' | 'danger' =>
    (({ queued: 'info', sent: 'success', failed: 'danger' }) as const)[status as 'queued'] ?? 'neutral';
const filters = reactive({ q: props.filters.q, status: props.filters.status ?? '' });
const list = useListQuery(() => props.baseUrl);
const chips = computed(() =>
    filterChips([
        { key: 'q', label: t('shared::admin.list_filter_bar.search'), value: props.filters.q },
        { key: 'status', label: t('notification::admin.logs_index.status'), value: props.filters.status, options: props.labels.log_status },
    ]),
);

const selected = ref<number[]>([]);
const resendForm = useForm({ ids: [] as number[] });
const failedIds = computed(() => props.logs.filter((log) => log.status === 'failed' && selected.value.includes(log.id)).map((log) => log.id));

async function resend(): Promise<void> {
    const confirmed = await confirmAction({
        title: t('notification::admin.logs_index.resend_confirm_title'),
        message: t('notification::admin.logs_index.resend_confirm_message'),
        confirmLabel: t('notification::admin.logs_index.resend'),
    });
    if (confirmed === false) return;
    resendForm.ids = failedIds.value;
    resendForm.post(`${props.baseUrl}/resend`, { preserveScroll: true, onSuccess: () => (selected.value = []) });
}

function search(page?: number, pageSize = props.pagination.per_page, sort = props.sort): void {
    list.visit({ ...filters, ...list.sortQuery(sort), page, per_page: pageSize });
}

function removeFilter(key: string): void {
    filters[key as keyof typeof filters] = '';
    search();
}

function changePageSize(pageSize: number): void {
    search(1, pageSize);
}
</script>

<template>
    <Head :title="t('notification::admin.logs_index.notification_log')" />
    <PageHeader :title="t('notification::admin.logs_index.notification_log')" :subtitle="t('notification::admin.logs_index.total_messages_recipients_masked', { total: pagination.total })">
    </PageHeader>

    <ListFilterBar :list="list" :chips="chips" @submit="search()" @remove="removeFilter">
        <input v-model="filters.q" :class="[inputClass, 'w-72']" :placeholder="t('notification::admin.logs_index.recipient_key_order_placed12')" :aria-label="t('notification::admin.logs_index.search_notification_log')" />
        <div class="w-40">
            <Select v-model="filters.status" :options="codeOptions(statuses, labels.log_status)" :empty-label="t('notification::admin.logs_index.all_statuses')" :aria-label="t('notification::admin.logs_index.status')" />
        </div>
        <button type="submit" :class="secondaryButton">{{ t('notification::admin.logs_index.apply') }}</button>
    </ListFilterBar>

    <DataTable v-model:selected="selected" :selectable="can.resend" :row-label="(row) => `${typeLabels[row.type] ?? row.type} ${row.recipient}`" :columns="columns" :rows="logs" :sort="sort" :list="list" @sort="(next) => search(1, pagination.per_page, next)" :row-class="() => 'align-top'" :empty-text="t('notification::admin.logs_index.no_messages_yet')">
        <template #bulk>
            <AdminButton variant="secondary" :disabled="resendForm.processing || failedIds.length === 0" data-resend-notifications @click="resend">{{ t('notification::admin.logs_index.resend') }}</AdminButton>
        </template>
        <template #cell-created_at="{ row }">
            {{ row.created_at }}
            <div v-if="row.sent_at" class="text-slate-400">{{ t('notification::admin.logs_index.sent_sent', { sent_at: row.sent_at }) }}</div>
        </template>
        <template #cell-type="{ row }">
            {{ typeLabels[row.type] ?? row.type }}
            <div class="text-xs text-slate-400">{{ row.channel }}</div>
        </template>
        <template #cell-status="{ row }">
            <StatusBadge :label="labels.log_status[row.status] ?? row.status" :tone="tone(row.status)" />
            <span class="ml-1 text-xs text-slate-500">{{ t('notification::admin.logs_index.attempts_attempts', { attempts: row.attempts }) }}</span>
        </template>
    </DataTable>

    <Pagination :page="pagination" @change="search($event)" @per-page-change="changePageSize" />
</template>
