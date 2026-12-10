<script setup lang="ts">
import DataTable from '@admin/Components/DataTable.vue';
import DateInput from '@admin/Components/DateInput.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import Select from '@admin/Components/Select.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { confirmAction } from '@admin/confirm';
import { t } from '@admin/i18n';
import { useListQuery } from '@admin/list';
import { inputClass, secondaryButton } from '@admin/styles';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

type Row = {
    id: number;
    rule: string | null;
    rule_url: string | null;
    trigger: string;
    status: string;
    status_label: string;
    order_number: string | null;
    order_url: string | null;
    customer_url: string | null;
    due_at: string | null;
    created_at: string | null;
    attempts: number;
    last_error: string | null;
    log: Array<{ step: string | null; result: string; note: string | null; at: string | null }>;
};

/** Lượt chạy của luật tự động hoá: lọc, xem từng bước, chạy lại lượt lỗi, huỷ lượt đang chờ (spec §7.3). */
const props = defineProps<{
    runs: { data: Row[]; current_page: number; last_page: number; from: number | null; to: number | null; total: number };
    filters: { rule: number | null; status: string | null; from: string | null; to: string | null; order: string; phone: string };
    rules: Array<{ value: number; label: string }>;
    statuses: Array<{ value: string; label: string }>;
    urls: { index: string; rules: string; retry: string; cancel: string };
    can: { manage: boolean };
}>();

const filters = reactive({ ...props.filters, rule: props.filters.rule ? Number(props.filters.rule) : null });
const list = useListQuery(() => props.urls.index);
const search = (page = 1) => list.visit({ ...filters, page });
const selected = ref<number[]>([]);
const open = ref<number | null>(null);

const tones: Record<string, 'neutral' | 'info' | 'success' | 'warning' | 'danger'> = {
    pending: 'info', running: 'info', waiting: 'warning', done: 'success', skipped: 'neutral', failed: 'danger', expired: 'neutral', cancelled: 'neutral',
};
const columns = computed(() => [
    { key: 'rule', label: t('vani-workflow::admin.runs.rule'), class: 'font-medium' },
    { key: 'subject', label: t('vani-workflow::admin.runs.subject') },
    { key: 'status', label: t('vani-workflow::admin.runs.status') },
    { key: 'created_at', label: t('vani-workflow::admin.runs.created'), class: 'whitespace-nowrap text-xs' },
]);

async function bulk(kind: 'retry' | 'cancel', ids: number[], clear: () => void): Promise<void> {
    const ok = await confirmAction({ title: t(`vani-workflow::admin.runs.confirm_${kind}`, { count: ids.length }), tone: kind === 'cancel' ? 'danger' : 'primary' });
    if (ok === false) return;
    router.post(kind === 'retry' ? props.urls.retry : props.urls.cancel, { ids }, { preserveScroll: true, onSuccess: clear });
}
</script>

<template>
    <div>
        <Head :title="t('vani-workflow::admin.runs.title')" />
        <PageHeader :title="t('vani-workflow::admin.runs.title')" :subtitle="t('vani-workflow::admin.runs.subtitle')">
            <Link :href="urls.rules" :class="secondaryButton">{{ t('vani-workflow::admin.runs.back') }}</Link>
        </PageHeader>

        <form class="mb-4 grid gap-2 sm:grid-cols-3 lg:grid-cols-6" @submit.prevent="search()">
            <Select v-model="filters.rule" :options="rules" :empty-label="t('vani-workflow::admin.runs.all_rules')" :empty-value="null as never" :aria-label="t('vani-workflow::admin.runs.rule')" @change="search()" />
            <Select v-model="filters.status" :options="statuses" :empty-label="t('vani-workflow::admin.runs.all_statuses')" :empty-value="null as never" :aria-label="t('vani-workflow::admin.runs.status')" @change="search()" />
            <DateInput v-model="filters.from" :aria-label="t('vani-workflow::admin.runs.from')" @update:model-value="search()" />
            <DateInput v-model="filters.to" :aria-label="t('vani-workflow::admin.runs.to')" @update:model-value="search()" />
            <input v-model="filters.order" :class="inputClass" :placeholder="t('vani-workflow::admin.runs.order')" />
            <input v-model="filters.phone" :class="inputClass" :placeholder="t('vani-workflow::admin.runs.phone')" />
            <button type="submit" class="sr-only">{{ t('vani-workflow::admin.runs.filter') }}</button>
        </form>

        <DataTable v-model:selected="selected" :columns="columns" :rows="runs.data" :selectable="can.manage" :loading="list.loading.value" :row-label="(row) => `#${row.id}`" :row-class="() => 'align-top'" :row-click="(row) => (open = open === row.id ? null : row.id)" :empty-text="t('vani-workflow::admin.runs.empty')">
            <template #bulk="{ selected: ids, clear }">
                <button type="button" class="rounded px-2 py-1 text-xs underline" @click="bulk('retry', ids as number[], clear)">{{ t('vani-workflow::admin.runs.retry') }}</button>
                <button type="button" class="rounded px-2 py-1 text-xs underline" @click="bulk('cancel', ids as number[], clear)">{{ t('vani-workflow::admin.runs.cancel') }}</button>
            </template>
            <template #cell-rule="{ row }">
                <Link v-if="row.rule_url" :href="row.rule_url" class="hover:underline" @click.stop>{{ row.rule }}</Link>
                <div class="text-xs text-slate-500">{{ row.trigger }} · #{{ row.id }}</div>
                <ol v-if="open === row.id" class="mt-2 space-y-1 border-l border-slate-200 pl-3 text-xs" data-workflow-run-log>
                    <li v-for="(entry, index) in row.log" :key="index">
                        <span class="text-slate-400">{{ entry.at }}</span> · <span v-if="entry.step">{{ entry.step }}: </span>{{ entry.result }}<span v-if="entry.note" class="text-slate-500"> — {{ entry.note }}</span>
                    </li>
                    <li v-if="!row.log.length" class="text-slate-400">{{ t('vani-workflow::admin.runs.no_log') }}</li>
                </ol>
            </template>
            <template #cell-subject="{ row }">
                <Link v-if="row.order_url" :href="row.order_url" class="font-mono text-sm text-indigo-600 hover:underline" @click.stop>{{ row.order_number }}</Link>
                <Link v-if="row.customer_url" :href="row.customer_url" class="block text-xs text-indigo-600 hover:underline" @click.stop>{{ t('vani-workflow::admin.runs.customer') }}</Link>
            </template>
            <template #cell-status="{ row }">
                <StatusBadge :label="row.status_label" :tone="tones[row.status] ?? 'neutral'" />
                <div v-if="row.due_at && (row.status === 'waiting' || row.status === 'pending')" class="mt-1 text-xs text-slate-500">{{ t('vani-workflow::admin.runs.due', { at: row.due_at }) }}</div>
                <div v-if="row.last_error" class="mt-1 max-w-xs text-xs text-red-700">{{ row.last_error }}</div>
            </template>
        </DataTable>
        <Pagination :current="runs.current_page" :last="runs.last_page" :from="runs.from" :to="runs.to" :total="runs.total" @change="(page) => search(page)" />
    </div>
</template>
