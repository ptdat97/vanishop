<script setup lang="ts">
import { t } from '@admin/i18n';
import AdminButton from '@admin/Components/AdminButton.vue';
import AdminPanel from '@admin/Components/AdminPanel.vue';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Pagination from '@admin/Components/Pagination.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { confirmAction } from '@admin/confirm';
import { useListQuery } from '@admin/list';
import type { ListPageProps } from '@admin/types';
import { Head, router, usePoll } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import QueueStalledWarning from '../../Components/QueueStalledWarning.vue';
import { type OperationTaskRow, operationRunDetails, operationRunTone, operationStatusTone } from '../../operationTasks';

const props = defineProps<{
    baseUrl: string;
    runUrl: string;
    canRun: boolean;
    worker: { command: string; minutes: number; horizon: boolean };
    labels: {
        operation_status: Record<string, string>;
        operation_run_status: Record<string, string>;
        operation_group: Record<string, string>;
        operation_trigger: Record<string, string>;
    };
    task: OperationTaskRow & { last_succeeded_at: string | null; last_failed_at: string | null; error: string | null };
    runs: Array<{
        id: number;
        status: string;
        trigger: string;
        staff: string | null;
        started_at: string;
        duration: string | null;
        exit_code: number | null;
        output: string | null;
        error: string | null;
    }>;
    pagination: ListPageProps;
}>();

const processing = ref(false);
const list = useListQuery(() => `${props.baseUrl}/${props.task.key}`);

const busy = computed(() => props.task.status === 'queued' || props.task.status === 'running');
const poll = usePoll(5000, { only: ['task', 'runs', 'pagination'] }, { autoStart: false });
watch(busy, (value) => (value ? poll.start() : poll.stop()), { immediate: true });

async function runNow(): Promise<void> {
    if (processing.value || busy.value) {
        return;
    }
    const confirmed = await confirmAction({
        title: t('extension::admin.operations_index.run_now'),
        message: t('extension::admin.operations_index.run_confirm', { count: 1 }),
        details: [...operationRunDetails([props.task]), props.task.manual_command],
        confirmLabel: t('extension::admin.operations_index.run_now'),
    });
    if (confirmed === false) {
        return;
    }
    processing.value = true;
    router.post(props.runUrl, { keys: [props.task.key] }, { preserveScroll: true, onFinish: () => (processing.value = false) });
}

function visit(page?: number, perPage = props.pagination.per_page): void {
    list.visit({ page, per_page: perPage });
}

/** Bảng của lệnh Artisan phải giữ nguyên dòng, cuộn ngang thay vì ngắt. */
function isTable(output: string): boolean {
    return /^\+-{2,}/m.test(output);
}

const columns = [
    { key: 'started_at', label: t('extension::admin.operations_show.started_at'), class: 'whitespace-nowrap text-xs' },
    { key: 'trigger', label: t('extension::admin.operations_show.trigger'), class: 'whitespace-nowrap text-xs' },
    { key: 'status', label: t('extension::admin.operations_show.result') },
    { key: 'duration', label: t('extension::admin.operations_show.duration'), class: 'whitespace-nowrap text-xs' },
    { key: 'output', label: t('extension::admin.operations_show.output'), class: 'text-xs' },
];
</script>

<template>
    <div>
        <Head :title="task.label" />
        <PageHeader :title="task.label" :subtitle="task.description" :back-url="baseUrl">
            <template #badges>
                <StatusBadge :label="labels.operation_status[task.status] ?? task.status" :tone="operationStatusTone(task.status)" />
            </template>
            <AdminButton v-if="canRun && task.runnable" :disabled="processing || busy" data-operation-run @click="runNow">
                {{ t('extension::admin.operations_index.run_now') }}
            </AdminButton>
        </PageHeader>

        <QueueStalledWarning v-if="task.waiting_long" :command="worker.command" :minutes="worker.minutes" :horizon="worker.horizon" />

        <AdminPanel as="section" class="mb-4 p-4 text-sm">
            <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="text-xs text-slate-500">{{ t('extension::admin.operations_show.command') }}</dt>
                    <dd><code class="text-xs">{{ task.command }}</code></dd>
                </div>
                <div v-if="task.runnable && task.manual_command !== task.command">
                    <dt class="text-xs text-slate-500">{{ t('extension::admin.operations_show.manual_command') }}</dt>
                    <dd><code class="text-xs">{{ task.manual_command }}</code></dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500">{{ t('extension::admin.operations_show.schedule') }}</dt>
                    <dd>{{ task.schedule }} · {{ labels.operation_group[task.group] ?? task.group }}</dd>
                </div>
                <div v-if="task.runnable">
                    <dt class="text-xs text-slate-500">{{ t('extension::admin.operations_show.run_mode') }}</dt>
                    <dd data-operation-run-mode>{{ t(`extension::admin.operations_show.run_modes.${task.unlimited ? 'unlimited' : task.run}`) }}</dd>
                </div>
                <div v-if="task.plugin">
                    <dt class="text-xs text-slate-500">{{ t('extension::admin.operations_show.plugin') }}</dt>
                    <dd><code class="text-xs">{{ task.plugin }}</code></dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500">{{ t('extension::admin.operations_show.last_run') }}</dt>
                    <dd>
                        {{ task.started_at ?? '—' }}
                        <span v-if="task.duration" class="text-slate-500"> · {{ task.duration }}</span>
                        <span v-if="task.trigger" class="text-slate-500"> · {{ labels.operation_trigger[task.trigger] ?? task.trigger }}</span>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500">{{ t('extension::admin.operations_show.last_succeeded') }}</dt>
                    <dd>{{ task.last_succeeded_at ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500">{{ t('extension::admin.operations_show.last_failed') }}</dt>
                    <dd>{{ task.last_failed_at ?? '—' }}</dd>
                </div>
            </dl>
            <p v-if="task.runnable && task.log" class="mt-3 text-xs text-slate-500" data-operation-background>{{ t('extension::admin.operations_show.background', { log: task.log }) }}</p>
            <p v-if="!task.runnable" class="mt-3 text-xs text-slate-500">{{ t('extension::admin.operations_show.not_runnable') }}</p>
        </AdminPanel>

        <AdminPanel v-if="task.failed && task.error" as="section" class="mb-4 border-red-200 p-4 text-sm" data-operation-error>
            <h2 class="mb-1 font-medium text-red-700">{{ t('extension::admin.operations_show.last_error') }}</h2>
            <pre class="text-xs break-words whitespace-pre-wrap text-red-700">{{ task.error }}</pre>
        </AdminPanel>

        <h2 class="mb-1 font-medium text-slate-900">{{ t('extension::admin.operations_show.history') }}</h2>
        <p class="mb-2 text-xs text-slate-500">{{ t('extension::admin.operations_show.history_hint') }}</p>

        <DataTable :columns="columns" :rows="runs" :list="list" :row-class="() => 'align-top'" :empty-text="t('extension::admin.operations_show.no_runs')">
            <template #cell-trigger="{ row }">
                {{ labels.operation_trigger[row.trigger] ?? row.trigger }}
                <div v-if="row.staff" class="text-slate-500">{{ row.staff }}</div>
            </template>
            <template #cell-status="{ row }">
                <StatusBadge :label="labels.operation_run_status[row.status] ?? row.status" :tone="operationRunTone(row.status)" />
                <div v-if="row.exit_code !== null && row.exit_code !== 0" class="mt-1 text-xs text-slate-500">{{ t('extension::admin.operations_show.exit_code', { code: row.exit_code }) }}</div>
            </template>
            <template #cell-duration="{ row }">{{ row.duration ?? '—' }}</template>
            <template #cell-output="{ row }">
                <pre v-if="row.error" class="max-w-2xl break-words whitespace-pre-wrap text-red-700">{{ row.error }}</pre>
                <pre v-if="row.output" class="max-h-48 max-w-2xl overflow-auto text-slate-600" :class="isTable(row.output) ? 'whitespace-pre' : 'break-words whitespace-pre-wrap'">{{ row.output }}</pre>
                <template v-if="!row.error && !row.output">—</template>
            </template>
        </DataTable>

        <Pagination :page="pagination" @change="visit($event)" @per-page-change="visit(1, $event)" />
    </div>
</template>
