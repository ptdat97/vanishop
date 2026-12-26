<script setup lang="ts">
import { t } from '@admin/i18n';
import AdminButton from '@admin/Components/AdminButton.vue';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import { confirmAction } from '@admin/confirm';
import { useListQuery } from '@admin/list';
import type { ListPageProps } from '@admin/types';
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    baseUrl: string;
    canRun: boolean;
    jobs: Array<{ id: string; name: string; class: string; queue: string; error: string; failed_at: string | null; retryable: boolean }>;
    pagination: ListPageProps;
}>();

const list = useListQuery(() => props.baseUrl);
const selected = ref<string[]>([]);
const processing = ref(false);
const retryable = computed(() => props.jobs.filter((job) => job.retryable && selected.value.includes(job.id)));

const columns = [
    { key: 'name', label: t('extension::admin.failed_jobs.job') },
    { key: 'error', label: t('extension::admin.failed_jobs.error'), class: 'text-xs break-words text-red-700' },
    { key: 'failed_at', label: t('extension::admin.failed_jobs.failed_at'), class: 'whitespace-nowrap text-xs' },
];

async function submit(action: 'retry' | 'dismiss', ids: string[]): Promise<void> {
    if (processing.value || ids.length === 0) return;
    const label = t(`extension::admin.failed_jobs.${action}`);
    const confirmed = await confirmAction({ title: label, message: t(`extension::admin.failed_jobs.${action}_confirm`, { count: ids.length }), confirmLabel: label });
    if (confirmed === false) return;
    processing.value = true;
    router.post(`${props.baseUrl}/${action}`, { ids }, { preserveScroll: true, onSuccess: () => (selected.value = []), onFinish: () => (processing.value = false) });
}

function visit(page: number, perPage = props.pagination.per_page): void {
    list.visit({ page, per_page: perPage });
}
</script>

<template>
    <div>
        <Head :title="t('extension::admin.failed_jobs.title')" />
        <PageHeader :title="t('extension::admin.failed_jobs.title')" :subtitle="t('extension::admin.failed_jobs.subtitle')" />

        <DataTable
            v-model:selected="selected"
            :columns="columns"
            :rows="jobs"
            :row-key="(job) => job.id"
            :row-label="(job) => job.name"
            :selection-key="(job) => job.id"
            :selectable="canRun"
            :loading="processing"
            :row-class="() => 'align-top'"
            :empty-text="t('extension::admin.failed_jobs.empty')"
        >
            <template #bulk>
                <AdminButton variant="secondary" :disabled="processing || retryable.length === 0" data-failed-jobs-retry @click="submit('retry', retryable.map((job) => job.id))">
                    {{ t('extension::admin.failed_jobs.retry') }}
                </AdminButton>
                <AdminButton variant="secondary" :disabled="processing || selected.length === 0" data-failed-jobs-dismiss @click="submit('dismiss', selected)">
                    {{ t('extension::admin.failed_jobs.dismiss') }}
                </AdminButton>
            </template>
            <template #cell-name="{ row }">
                <div class="font-medium text-slate-900">{{ row.name }}</div>
                <code class="mt-1 block text-[11px] break-all text-slate-400">{{ row.class }}</code>
                <div class="mt-0.5 text-xs text-slate-500">{{ t('extension::admin.failed_jobs.queue', { queue: row.queue }) }}</div>
                <p v-if="!row.retryable" class="mt-1 max-w-md text-xs text-amber-700" data-not-retryable>{{ t('extension::admin.failed_jobs.not_retryable') }}</p>
            </template>
        </DataTable>

        <Pagination :page="pagination" @change="visit($event)" @per-page-change="visit(1, $event)" />
    </div>
</template>
