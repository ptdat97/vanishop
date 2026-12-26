<script setup lang="ts">
import { t } from '@admin/i18n';
import AdminButton from '@admin/Components/AdminButton.vue';
import DataTable from '@admin/Components/DataTable.vue';
import PageHeader from '@admin/Components/PageHeader.vue';
import Select from '@admin/Components/Select.vue';
import StatusBadge from '@admin/Components/StatusBadge.vue';
import { confirmAction } from '@admin/confirm';
import { codeOptions, labelOptions } from '@admin/options';
import { inputClass } from '@admin/styles';
import { Head, router, usePoll } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import QueueStalledWarning from '../../Components/QueueStalledWarning.vue';
import { type OperationTaskRow, operationRunDetails, operationStatusTone } from '../../operationTasks';

const props = defineProps<{
    baseUrl: string;
    runUrl: string;
    runLimit: number;
    canRun: boolean;
    worker: { command: string; minutes: number; horizon: boolean };
    labels: {
        operation_status: Record<string, string>;
        operation_group: Record<string, string>;
        operation_trigger: Record<string, string>;
        operation_run_type: Record<string, string>;
    };
    groups: string[];
    tasks: OperationTaskRow[];
}>();

const q = ref('');
const group = ref('');
const status = ref('');
const runType = ref('');
const selected = ref<string[]>([]);
const processing = ref(false);

const shown = computed(() => {
    const term = q.value.trim().toLowerCase();

    return props.tasks.filter(
        (task) =>
            (!term || [task.label, task.description, task.command].some((text) => text.toLowerCase().includes(term))) &&
            (!group.value || task.group === group.value) &&
            (!status.value || task.status === status.value) &&
            (!runType.value || (task.runnable && task.run === runType.value)),
    );
});

/** Lượt chạy tay chờ quá lâu: worker queue `bulk` không chạy. */
const stalled = computed(() => props.tasks.some((task) => task.waiting_long));

const attention = computed(() => props.tasks.filter((task) => ['failed', 'interrupted', 'overdue'].includes(task.status)).length);

/** Có tác vụ đang chờ/đang chạy: tự tải lại danh sách để thấy kết quả. */
const busy = computed(() => props.tasks.some((task) => task.status === 'queued' || task.status === 'running'));
const poll = usePoll(5000, { only: ['tasks'] }, { autoStart: false });
watch(busy, (value) => (value ? poll.start() : poll.stop()), { immediate: true });

const selectedRunnable = computed(() => props.tasks.filter((task) => task.runnable && selected.value.includes(task.key)));

async function runSelected(): Promise<void> {
    const tasks = selectedRunnable.value;
    if (processing.value || tasks.length === 0 || tasks.length > props.runLimit) {
        return;
    }
    const confirmed = await confirmAction({
        title: t('extension::admin.operations_index.run_now'),
        message: t('extension::admin.operations_index.run_confirm', { count: tasks.length }),
        details: operationRunDetails(tasks),
        confirmLabel: t('extension::admin.operations_index.run_now'),
    });
    if (confirmed === false) {
        return;
    }
    processing.value = true;
    router.post(
        props.runUrl,
        { keys: tasks.map((task) => task.key) },
        {
            preserveScroll: true,
            onSuccess: () => (selected.value = []),
            onFinish: () => (processing.value = false),
        },
    );
}

const columns = [
    { key: 'label', label: t('extension::admin.operations_index.task') },
    { key: 'group', label: t('extension::admin.operations_index.group'), class: 'whitespace-nowrap text-xs text-slate-600' },
    { key: 'run', label: t('extension::admin.operations_index.run_type'), class: 'whitespace-nowrap' },
    { key: 'schedule', label: t('extension::admin.operations_index.schedule'), class: 'whitespace-nowrap text-xs' },
    { key: 'status', label: t('extension::admin.operations_index.status') },
    { key: 'started_at', label: t('extension::admin.operations_index.last_run'), class: 'whitespace-nowrap text-xs' },
];
</script>

<template>
    <div>
        <Head :title="t('extension::admin.operations_index.title')" />
        <PageHeader :title="t('extension::admin.operations_index.title')" :subtitle="t('extension::admin.operations_index.subtitle')" />

        <QueueStalledWarning v-if="stalled" :command="worker.command" :minutes="worker.minutes" :horizon="worker.horizon" />

        <div class="mb-3 flex flex-wrap items-center gap-2">
            <input v-model="q" :class="[inputClass, 'w-72']" :placeholder="t('extension::admin.operations_index.search')" :aria-label="t('extension::admin.operations_index.search')" />
            <div class="w-52">
                <Select v-model="group" :options="codeOptions(groups, labels.operation_group)" :empty-label="t('extension::admin.operations_index.all_groups')" :aria-label="t('extension::admin.operations_index.group')" />
            </div>
            <div class="w-44">
                <Select v-model="status" :options="labelOptions(labels.operation_status)" :empty-label="t('extension::admin.operations_index.all_statuses')" :aria-label="t('extension::admin.operations_index.status')" />
            </div>
            <div class="w-44">
                <Select v-model="runType" :options="labelOptions(labels.operation_run_type)" :empty-label="t('extension::admin.operations_index.all_run_types')" :aria-label="t('extension::admin.operations_index.run_type')" />
            </div>
            <span v-if="attention" class="text-sm text-red-700" data-operations-attention>{{ t('extension::admin.operations_index.attention', { count: attention }) }}</span>
            <span v-if="busy" class="ml-auto text-xs text-indigo-700" aria-live="polite">{{ t('extension::admin.operations_index.auto_refresh') }}</span>
        </div>

        <DataTable
            v-model:selected="selected"
            :columns="columns"
            :rows="shown"
            :row-key="(task) => task.key"
            :row-label="(task) => task.label"
            :row-url="(task) => `${baseUrl}/${task.key}`"
            :selection-key="(task) => task.key"
            :selectable="canRun"
            :loading="processing"
            :row-class="() => 'align-top'"
            :empty-text="t('extension::admin.operations_index.no_tasks')"
        >
            <template #bulk>
                <AdminButton variant="secondary" :disabled="processing || selectedRunnable.length === 0 || selectedRunnable.length > runLimit" data-operations-run @click="runSelected">
                    {{ t('extension::admin.operations_index.run_now') }}
                </AdminButton>
                <p v-if="selectedRunnable.length > runLimit" class="text-sm text-white">{{ t('extension::admin.operations_index.run_limit', { limit: runLimit }) }}</p>
            </template>

            <template #cell-label="{ row }">
                <div class="font-medium text-slate-900">{{ row.label }}</div>
                <div class="mt-0.5 max-w-xl text-xs text-slate-500">{{ row.description }}</div>
                <code class="mt-1 block text-[11px] text-slate-400">{{ row.command }}</code>
            </template>
            <template #cell-group="{ row }">{{ labels.operation_group[row.group] ?? row.group }}</template>
            <template #cell-run="{ row }">
                <StatusBadge v-if="row.runnable" :label="labels.operation_run_type[row.run] ?? row.run" :tone="row.run === 'now' ? 'info' : 'neutral'" data-operation-run-type />
                <template v-else>—</template>
            </template>
            <template #cell-status="{ row }">
                <StatusBadge :label="labels.operation_status[row.status] ?? row.status" :tone="operationStatusTone(row.status)" />
            </template>
            <template #cell-started_at="{ row }">
                <template v-if="row.started_at">
                    {{ row.started_at }}
                    <div class="text-slate-400">
                        {{ labels.operation_trigger[row.trigger ?? ''] ?? '' }}<template v-if="row.duration"> · {{ row.duration }}</template>
                    </div>
                </template>
                <template v-else>—</template>
            </template>
        </DataTable>
    </div>
</template>
